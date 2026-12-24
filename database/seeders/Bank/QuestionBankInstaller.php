<?php

namespace Database\Seeders\Bank;

use App\Models\User;
use App\Modules\Matching\Models\MatchingRule;
use App\Modules\Members\Enums\Education;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Questionnaires\Models\MemberAnswer;
use App\Modules\Questionnaires\Models\Question;
use App\Modules\Questionnaires\Models\Questionnaire;
use App\Modules\Questionnaires\Models\QuestionnaireDomain;
use App\Modules\Questionnaires\Models\QuestionnaireSubdomain;
use App\Modules\Questionnaires\Services\QuestionnaireAuthoring;
use Illuminate\Support\Facades\DB;

/**
 * Installs the question bank (docs/COMPATIBILITY-DESIGN.md) without touching anything an
 * administrator already changed: missing domains, subdomains and domain questionnaires are
 * created and published; the basic questionnaire gets the new essential questions once; the
 * three replaced Phase 3 questions hand their answers over to their successors.
 * Safe to run repeatedly (php artisan questionnaires:install-bank).
 */
class QuestionBankInstaller
{
    /** Phase 3 question → successor. */
    public const REPLACED = ['wants_children' => 'children.want', 'work_after_marriage' => 'career.spouse_work', 'relocation' => 'residence.relocate_city'];

    /** Phase 3 questions kept in the basic questionnaire (domain for listings; never scored). */
    private const KEPT_DOMAINS = ['life_priority' => 'future', 'hobbies' => 'leisure', 'siblings' => 'family', 'favorite_book' => 'leisure', 'marriage_target' => 'commitment'];

    private array $log = [];

    public function __construct(private readonly QuestionnaireAuthoring $authoring) {}

    /** @return list<string> what was done */
    public function install(?User $actor = null): array
    {
        $bank = BankLoader::domains();
        $this->domains($bank);
        $this->basic($bank, $actor);
        $this->domainQuestionnaires($bank, $actor);
        $this->migrateReplacedAnswers();
        $this->retireReplacedRules();

        return $this->log;
    }

    private function domains(array $bank): void
    {
        foreach ($bank as $i => $d) {
            $meta = $d['domain'];
            $domain = QuestionnaireDomain::firstOrCreate(['key' => $meta['key']], [
                'title' => $meta['title'], 'description' => $meta['description'] ?? null, 'purpose_text' => $meta['purpose'] ?? null,
                'weight' => $meta['weight'] ?? 1, 'hard_constraints_allowed' => $meta['hard'] ?? false,
                'default_sensitivity' => $meta['sensitivity'] ?? 'low', 'sort_order' => ($i + 1) * 10,
            ]);
            if ($domain->wasRecentlyCreated) {
                $this->log[] = "domain {$meta['key']}";
            }
            $order = 0;
            foreach ($d['subdomains'] as $key => $title) {
                QuestionnaireSubdomain::firstOrCreate(['questionnaire_domain_id' => $domain->id, 'key' => $key], ['title' => $title, 'sort_order' => ($order += 10)]);
            }
        }

        foreach (self::KEPT_DOMAINS as $key => $domainKey) {
            Question::where('key', $key)->whereNull('questionnaire_domain_id')->update(['questionnaire_domain_id' => QuestionnaireDomain::where('key', $domainKey)->value('id')]);
        }
    }

    private function domainQuestionnaires(array $bank, ?User $actor): void
    {
        foreach ($bank as $i => $d) {
            $key = 'domain.'.$d['domain']['key'];
            if (Questionnaire::where('key', $key)->exists()) {
                continue;
            }
            $questions = array_values(array_filter($d['questions'], fn ($q) => ! $q['basic']));
            $questionnaire = $this->authoring->createQuestionnaire([
                'key' => $key, 'kind' => Questionnaire::KIND_ASSESSMENT, 'domain' => $d['domain']['key'],
                'title' => $d['domain']['title'], 'description' => $d['domain']['description'] ?? null,
                'estimated_minutes' => max(3, (int) ceil(count($questions) * 0.5)), 'sort_order' => ($i + 1) * 10,
            ], $actor);
            $draft = $this->authoring->draftFor($questionnaire, $actor);
            $this->addQuestions($draft, $questions);
            $this->authoring->publish($draft, $actor, 'نسخهٔ نخست بانک پرسش');
            $this->log[] = "questionnaire {$key} (".count($questions).' questions)';
        }
    }

    private function basic(array $bank, ?User $actor): void
    {
        $new = [];
        foreach ($bank as $d) {
            foreach ($d['questions'] as $q) {
                if ($q['basic']) {
                    $new[] = $q;
                }
            }
        }

        $basic = Questionnaire::where('key', 'basic')->first();
        if ($basic === null) {
            $basic = $this->authoring->createQuestionnaire([
                'key' => 'basic', 'kind' => Questionnaire::KIND_BASIC, 'title' => 'شناخت و ترجیحات پایه', 'estimated_minutes' => 10,
                'description' => 'پرسش‌های اصلی که برای پیشنهاد افراد مناسب و ارسال درخواست آشنایی لازم است.',
            ], $actor);
            $draft = $this->authoring->draftFor($basic, $actor);
            $this->addQuestions($draft, $this->legacySpecs('preferences'));
            $this->addQuestions($draft, $new);
            $this->addQuestions($draft, $this->legacySpecs('about'));
            $this->authoring->publish($draft, $actor, 'پرسشنامهٔ پایه');
            $this->log[] = 'questionnaire basic (new)';

            return;
        }

        $published = $basic->publishedVersion;
        $hasNew = $published && $published->items()->whereHas('questionVersion.question', fn ($q) => $q->where('key', 'children.want'))->exists();
        if ($hasNew) {
            return;
        }

        $basic->update(['kind' => Questionnaire::KIND_BASIC, 'title' => 'شناخت و ترجیحات پایه', 'estimated_minutes' => 10, 'is_active' => true]);
        $draft = $this->authoring->draftFor($basic, $actor);
        foreach ($draft->items()->with('questionVersion.question')->get() as $item) {
            if (array_key_exists($item->questionVersion->question->key, self::REPLACED)) {
                $this->authoring->removeItem($draft, $item->id);
            }
        }
        // New essentials go right after the preference questions.
        $position = (int) $draft->items()->whereHas('questionVersion.question', fn ($q) => $q->where('key', 'like', 'pref_%'))->max('sort_order');
        foreach ($draft->items()->where('sort_order', '>', $position)->get() as $item) {
            $item->update(['sort_order' => $item->sort_order + 1000]);
        }
        foreach ($new as $i => $q) {
            $this->addQuestion($draft, $q + ['sort_order' => $position + ($i + 1)]);
        }
        $this->setConditions($draft, $new);
        $this->authoring->publish($draft, $actor, 'افزودن پرسش‌های اصلی ارزیابی هم‌خوانی');
        Question::whereIn('key', array_keys(self::REPLACED))->update(['is_active' => false]);
        $this->log[] = 'questionnaire basic (new version)';
    }

    private function addQuestions($draft, array $specs): void
    {
        foreach ($specs as $spec) {
            $this->addQuestion($draft, $spec);
        }
        $this->setConditions($draft, $specs);
    }

    private function addQuestion($draft, array $spec): void
    {
        if ($existing = Question::where('key', $spec['key'])->first()) {
            $this->authoring->attachQuestion($draft, $existing);

            return;
        }
        $this->authoring->addQuestion($draft, $spec);
    }

    private function setConditions($draft, array $specs): void
    {
        foreach ($specs as $spec) {
            if (empty($spec['cond'])) {
                continue;
            }
            [$key, $operator, $value] = $spec['cond'] + [null, null, null];
            // The version this draft uses for the question (a new question has no current version yet).
            $versionId = (int) $draft->items()->whereHas('questionVersion.question', fn ($q) => $q->where('key', $spec['key']))->value('question_version_id');
            $this->authoring->setConditions($draft, $versionId, [[['key' => $key, 'facet' => $spec['cond'][3] ?? 'self', 'operator' => $operator, 'value' => $value]]]);
        }
    }

    /** Phase 3 questions as specs (fresh installs only; existing ones keep their version 1). */
    private function legacySpecs(string $group): array
    {
        $educations = collect(Education::cases())->map(fn ($e) => [$e->value, $e->label()])->all();
        $pref = fn (string $key, string $type, string $title, array $extra = []) => $extra + [
            'key' => $key, 'type' => $type, 'title' => $title, 'facets' => ['expectation'], 'primary' => 'expectation',
            'visibility' => 'private', 'affects_score' => false, 'rules' => [],
        ];
        $about = fn (string $key, string $type, string $title, array $extra = []) => $extra + [
            'key' => $key, 'type' => $type, 'title' => $title, 'facets' => ['self'], 'domain' => self::KEPT_DOMAINS[$key] ?? null,
            'visibility' => 'summary', 'affects_score' => false, 'rules' => [],
        ];

        return match ($group) {
            'preferences' => [
                $pref('pref_age_range', 'range', 'همسر آینده‌تان در چه بازهٔ سنی باشد؟', ['required' => true, 'min' => 18, 'max' => 80, 'unit' => 'سال']),
                $pref('pref_marital', 'multiple', 'چه وضعیت تأهل قبلی برای همسر آینده‌تان پذیرفتنی است؟', ['required' => true,
                    'options' => [['single', 'هرگز ازدواج نکرده'], ['divorced', 'متارکه'], ['widowed', 'همسر فوت‌شده']]]),
                $pref('pref_education', 'multiple', 'چه سطح تحصیلاتی برای همسرتان پذیرفتنی است؟', ['options' => $educations]),
                $pref('pref_smoking', 'multiple', 'کدام وضعیت دخانیات برای همسرتان پذیرفتنی است؟',
                    ['options' => [['no', 'استفاده نمی‌کند'], ['sometimes', 'گاهی'], ['yes', 'استفاده می‌کند']]]),
                $pref('pref_height_range', 'range', 'قد همسرتان در چه بازه‌ای باشد؟ (اختیاری)', ['min' => 140, 'max' => 220, 'unit' => 'سانتی‌متر']),
            ],
            'about' => [
                $about('life_priority', 'select', 'مهم‌ترین اولویت زندگی‌تان در چند سال آینده چیست؟', ['visibility' => 'public',
                    'options' => [['family', 'تشکیل و رسیدگی به خانواده'], ['career', 'پیشرفت شغلی'], ['education', 'ادامه تحصیل'], ['faith', 'رشد معنوی'], ['balance', 'تعادل میان همه']]]),
                $about('hobbies', 'multiple', 'به چه چیزهایی علاقه دارید؟', ['visibility' => 'public',
                    'options' => [['reading', 'کتاب‌خوانی'], ['sport', 'ورزش'], ['travel', 'سفر'], ['nature', 'طبیعت‌گردی'], ['music', 'موسیقی'],
                        ['cinema', 'سینما'], ['cooking', 'آشپزی'], ['art', 'هنر'], ['volunteer', 'کار داوطلبانه'], ['tech', 'فناوری']]]),
                $about('siblings', 'number', 'چند خواهر و برادر دارید؟', ['min' => 0, 'max' => 20]),
                $about('favorite_book', 'text', 'کتاب یا فیلمی که روی شما اثر گذاشته', ['visibility' => 'public']),
                $about('marriage_target', 'date', 'برای ازدواج چه زمانی را در نظر دارید؟ (تقریبی)'),
            ],
        };
    }

    /** Answers to the three replaced questions move to their successors (once; never overwriting). */
    private function migrateReplacedAnswers(): void
    {
        $map = [
            'wants_children' => fn ($v) => match ($v) {
                'yes' => ['self' => 'yes'], 'no' => ['self' => 'no'], default => ['undecided' => true],
            },
            // The old question asked only for an opinion about the spouse working: it becomes the
            // expectation, and the member is asked to confirm and add their own plan.
            'work_after_marriage' => fn ($v) => ['expectation' => match ($v) {
                'prefer_not' => ['not_working'], default => ['full_time', 'part_time', 'depends', 'not_working'],
            }],
            'relocation' => fn ($v) => ['self' => in_array($v, ['yes', 'maybe', 'no'], true) ? $v : 'maybe'],
        ];

        $touched = [];
        foreach (self::REPLACED as $oldKey => $newKey) {
            $old = Question::where('key', $oldKey)->first();
            $new = Question::where('key', $newKey)->first();
            if (! $old || ! $new) {
                continue;
            }
            foreach (MemberAnswer::with('questionVersion')->where('question_id', $old->id)->get() as $answer) {
                if (MemberAnswer::where(['user_id' => $answer->user_id, 'question_id' => $new->id])->exists()) {
                    continue;
                }
                $payload = $map[$oldKey]($answer->primaryValue());
                MemberAnswer::create([
                    'user_id' => $answer->user_id, 'question_id' => $new->id, 'question_version_id' => $new->current_version_id,
                    'payload' => $payload, 'revision' => 1, 'answered_at' => $answer->answered_at ?? now(),
                    'needs_reconfirmation' => $oldKey === 'work_after_marriage',
                ]);
                $touched[$answer->user_id] = true;
            }
        }
        if ($touched !== []) {
            DB::table('member_compatibility_vectors')->whereIn('user_id', array_keys($touched))->delete();
            foreach (array_keys($touched) as $userId) {
                MemberProfile::touchMatching($userId);
            }
            $this->log[] = 'migrated answers of '.count($touched).' members';
        }
    }

    /** Profile-level rules on replaced questions: the assessment now covers these topics. */
    private function retireReplacedRules(): void
    {
        $count = MatchingRule::where('is_active', true)->where(function ($q) {
            foreach (array_keys(self::REPLACED) as $key) {
                $q->orWhere('left_source', 'question:'.$key)->orWhere('right_source', 'question:'.$key);
            }
        })->update(['is_active' => false]);
        if ($count > 0) {
            $this->log[] = "retired {$count} matching rules";
        }
    }
}
