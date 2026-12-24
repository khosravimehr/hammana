<?php

namespace App\Modules\Questionnaires\Services;

use App\Models\User;
use App\Modules\Matching\Assessment\RulesetRepository;
use App\Modules\Questionnaires\Enums\Facet;
use App\Modules\Questionnaires\Enums\MatchMethod;
use App\Modules\Questionnaires\Enums\MatchStrategy;
use App\Modules\Questionnaires\Enums\QuestionType;
use App\Modules\Questionnaires\Enums\Sensitivity;
use App\Modules\Questionnaires\Enums\VersionStatus;
use App\Modules\Questionnaires\Enums\Visibility;
use App\Modules\Questionnaires\Models\FrozenGuard;
use App\Modules\Questionnaires\Models\Question;
use App\Modules\Questionnaires\Models\QuestionCondition;
use App\Modules\Questionnaires\Models\Questionnaire;
use App\Modules\Questionnaires\Models\QuestionnaireDomain;
use App\Modules\Questionnaires\Models\QuestionnaireSubdomain;
use App\Modules\Questionnaires\Models\QuestionnaireVersion;
use App\Modules\Questionnaires\Models\QuestionnaireVersionItem;
use App\Modules\Questionnaires\Models\QuestionVersion;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Question bank authoring (admin UI and seeders). Published content is never edited:
 * changes go into a draft questionnaire version, and editing a question that a published
 * version uses creates a new question version. Publishing validates the draft, archives the
 * previous version and flags answers whose meaning changed for reconfirmation.
 *
 * A question spec (array):
 *   key, domain, subdomain, type, title, topic, description, example, purpose, facets[], primary,
 *   facet_labels[], min, max, step, unit, min_label, max_label, max_choices, required, sensitivity,
 *   visibility, affects_score, dealbreaker, importance, weight, strategy, complementary,
 *   options: list<[value, label, ordinal?, description?]>,
 *   rules: list<[strategy, method, left, right, right_key?, params?, combine?, share?]>
 */
class QuestionnaireAuthoring
{
    public function __construct(private readonly AuditLogger $audit, private readonly RulesetRepository $rulesets) {}

    public function createQuestionnaire(array $data, ?User $actor = null): Questionnaire
    {
        return DB::transaction(function () use ($data, $actor) {
            $questionnaire = Questionnaire::create([
                'key' => $data['key'], 'kind' => $data['kind'] ?? Questionnaire::KIND_ASSESSMENT,
                'questionnaire_domain_id' => isset($data['domain']) ? QuestionnaireDomain::where('key', $data['domain'])->value('id') : ($data['questionnaire_domain_id'] ?? null),
                'title' => $data['title'], 'description' => $data['description'] ?? null,
                'estimated_minutes' => $data['estimated_minutes'] ?? null, 'is_active' => $data['is_active'] ?? true, 'sort_order' => $data['sort_order'] ?? 0,
            ]);
            QuestionnaireVersion::create(['questionnaire_id' => $questionnaire->id, 'version' => 1, 'status' => VersionStatus::Draft, 'created_by' => $actor?->id]);
            $this->audit->log('questionnaire.created', $questionnaire, ['key' => $questionnaire->key], $actor);

            return $questionnaire;
        });
    }

    /** The open draft, or a new one copied from the published version. */
    public function draftFor(Questionnaire $questionnaire, ?User $actor = null): QuestionnaireVersion
    {
        if ($draft = $questionnaire->versions()->where('status', VersionStatus::Draft->value)->first()) {
            return $draft;
        }

        return DB::transaction(function () use ($questionnaire, $actor) {
            $published = $questionnaire->versions()->where('status', VersionStatus::Published->value)->first();
            $draft = QuestionnaireVersion::create([
                'questionnaire_id' => $questionnaire->id, 'version' => (int) $questionnaire->versions()->max('version') + 1,
                'status' => VersionStatus::Draft, 'created_by' => $actor?->id,
            ]);
            if ($published) {
                foreach ($published->items as $item) {
                    QuestionnaireVersionItem::create($item->only(['question_version_id', 'questionnaire_subdomain_id', 'sort_order', 'required_override']) + ['questionnaire_version_id' => $draft->id]);
                }
                foreach ($published->conditions as $c) {
                    QuestionCondition::create($c->only(['question_version_id', 'group_no', 'depends_on_question_key', 'facet', 'operator', 'value']) + ['questionnaire_version_id' => $draft->id]);
                }
            }

            return $draft;
        });
    }

    /** Adds a new question (new key) to a draft. */
    public function addQuestion(QuestionnaireVersion $draft, array $spec, ?User $actor = null): QuestionVersion
    {
        $this->assertDraft($draft);
        if (Question::where('key', $spec['key'])->exists()) {
            throw new InvalidArgumentException('key_taken');
        }

        return DB::transaction(function () use ($draft, $spec) {
            [$domainId, $subdomainId] = $this->domainIds($spec);
            $question = Question::create([
                'key' => $spec['key'], 'questionnaire_domain_id' => $domainId, 'questionnaire_subdomain_id' => $subdomainId,
                'text' => $spec['title'], 'type' => $spec['type'], 'is_active' => true,
            ]);
            $version = $this->createVersion($question, $spec, 1);
            QuestionnaireVersionItem::create([
                'questionnaire_version_id' => $draft->id, 'question_version_id' => $version->id, 'questionnaire_subdomain_id' => $subdomainId,
                'sort_order' => $spec['sort_order'] ?? ((int) $draft->items()->max('sort_order') + 10),
            ]);

            return $version;
        });
    }

    /** Adds an existing question (its current version) to a draft, e.g. moving it between questionnaires. */
    public function attachQuestion(QuestionnaireVersion $draft, Question $question): QuestionnaireVersionItem
    {
        $this->assertDraft($draft);

        return QuestionnaireVersionItem::firstOrCreate(
            ['questionnaire_version_id' => $draft->id, 'question_version_id' => $question->current_version_id],
            ['questionnaire_subdomain_id' => $question->questionnaire_subdomain_id, 'sort_order' => (int) $draft->items()->max('sort_order') + 10],
        );
    }

    /**
     * Changes a question inside a draft. A version that a published questionnaire already uses
     * is never edited: a new version replaces it in this draft.
     */
    public function reviseQuestion(QuestionnaireVersion $draft, Question $question, array $spec): QuestionVersion
    {
        $this->assertDraft($draft);
        $item = $draft->items()->whereIn('question_version_id', $question->versions()->pluck('id'))->firstOrFail();

        return DB::transaction(function () use ($draft, $question, $spec, $item) {
            [$domainId, $subdomainId] = $this->domainIds($spec + ['domain_id' => $question->questionnaire_domain_id]);
            $question->update(['questionnaire_domain_id' => $domainId, 'questionnaire_subdomain_id' => $subdomainId]);
            $current = QuestionVersion::findOrFail($item->question_version_id);

            if (FrozenGuard::questionVersionIsFrozen($current->id) || $this->usedElsewhere($current->id, $draft->id)) {
                $version = $this->createVersion($question, $spec + ['key' => $question->key], (int) $question->versions()->max('version') + 1);
                $item->update(['question_version_id' => $version->id, 'questionnaire_subdomain_id' => $subdomainId]);
                QuestionCondition::where(['questionnaire_version_id' => $draft->id, 'question_version_id' => $current->id])->update(['question_version_id' => $version->id]);

                return $version;
            }

            $current->options()->delete();
            $current->rules()->delete();
            $current->update($this->versionAttributes($spec));
            $this->writeOptionsAndRules($current, $spec);
            $current->update(['answer_schema_hash' => $this->schemaHash($current->fresh('options'))]);
            $item->update(['questionnaire_subdomain_id' => $subdomainId]);

            return $current->fresh(['options', 'rules']);
        });
    }

    public function removeItem(QuestionnaireVersion $draft, int $itemId): void
    {
        $this->assertDraft($draft);
        $item = $draft->items()->findOrFail($itemId);
        QuestionCondition::where(['questionnaire_version_id' => $draft->id, 'question_version_id' => $item->question_version_id])->delete();
        $item->delete();
    }

    public function moveItem(QuestionnaireVersion $draft, int $itemId, int $direction): void
    {
        $this->assertDraft($draft);
        $items = $draft->items()->get()->values();
        $index = $items->search(fn ($i) => $i->id === $itemId);
        $swap = $index === false ? false : $index + ($direction < 0 ? -1 : 1);
        if ($index === false || ! isset($items[$swap])) {
            return;
        }
        DB::transaction(function () use ($items, $index, $swap) {
            foreach ($items as $i => $item) {
                $position = $i === $index ? $swap : ($i === $swap ? $index : $i);
                $item->update(['sort_order' => ($position + 1) * 10]);
            }
        });
    }

    /**
     * Replaces the conditions of one question in a draft.
     *
     * @param  list<list<array{key: string, facet?: string, operator: string, value?: mixed}>>  $groups
     */
    public function setConditions(QuestionnaireVersion $draft, int $questionVersionId, array $groups): void
    {
        $this->assertDraft($draft);
        DB::transaction(function () use ($draft, $questionVersionId, $groups) {
            QuestionCondition::where(['questionnaire_version_id' => $draft->id, 'question_version_id' => $questionVersionId])->delete();
            foreach (array_values($groups) as $g => $group) {
                foreach ($group as $c) {
                    if (! array_key_exists($c['operator'], QuestionCondition::OPERATORS)) {
                        throw new InvalidArgumentException('operator');
                    }
                    QuestionCondition::create([
                        'questionnaire_version_id' => $draft->id, 'question_version_id' => $questionVersionId, 'group_no' => $g + 1,
                        'depends_on_question_key' => $c['key'], 'facet' => $c['facet'] ?? 'self', 'operator' => $c['operator'], 'value' => $c['value'] ?? null,
                    ]);
                }
            }
        });
    }

    /** @return list<string> Persian problems that block publishing */
    public function problems(QuestionnaireVersion $draft): array
    {
        $problems = [];
        $items = $draft->items()->with(['questionVersion.question.domain', 'questionVersion.options', 'questionVersion.rules'])->get();
        if ($items->isEmpty()) {
            $problems[] = 'این نسخه هیچ پرسشی ندارد.';
        }
        $order = [];
        foreach ($items as $position => $item) {
            $order[$item->questionVersion->question->key] = $position;
        }
        $knownKeys = Question::pluck('key')->flip();

        foreach ($items as $position => $item) {
            $v = $item->questionVersion;
            $key = $v->question->key;
            $label = "«{$key}»";
            if ($v->type->hasOptions() && $v->options->where('is_active', true)->count() < 2) {
                $problems[] = "پرسش {$label} دست‌کم دو گزینه لازم دارد.";
            }
            if ($v->type === QuestionType::Scale && ($v->min === null || $v->max === null || $v->max <= $v->min)) {
                $problems[] = "طیف پرسش {$label} کمینه و بیشینهٔ معتبر ندارد.";
            }
            if ($v->affects_score && $v->rules->isEmpty()) {
                $problems[] = "پرسش {$label} در امتیاز اثر دارد اما قاعدهٔ تطبیق ندارد.";
            }
            if ($v->affects_score && $v->type->isFreeText()) {
                $problems[] = "پاسخ متنی آزاد پرسش {$label} نمی‌تواند در امتیاز اثر داشته باشد.";
            }
            if ($v->affects_score && $v->question->questionnaire_domain_id === null) {
                $problems[] = "پرسش {$label} حوزه ندارد.";
            }
            if ($v->dealbreaker_allowed && (! $v->hasFacet(Facet::Importance) || ! $v->rules->contains(fn ($r) => $r->strategy === MatchStrategy::Constraint))) {
                $problems[] = "برای اینکه پرسش {$label} شرط غیرقابل‌مذاکره بپذیرد، باید «اهمیت» و یک قاعدهٔ «شرط و انتظار» داشته باشد.";
            }
            if ($v->sensitivity === Sensitivity::High && $v->dealbreaker_allowed && ! ($v->question->domain?->hard_constraints_allowed)) {
                $problems[] = "پرسش حساس {$label} در حوزه‌ای است که شرط غیرقابل‌مذاکره نمی‌پذیرد.";
            }
            foreach ($v->rules as $rule) {
                foreach ([$rule->left_facet, $rule->right_facet] as $facet) {
                    $target = $facet === $rule->right_facet && $rule->right_question_key ? null : $v;
                    if ($target && ! $target->hasFacet($facet)) {
                        $problems[] = "قاعدهٔ پرسش {$label} از بخش «{$facet}» استفاده می‌کند که این پرسش ندارد.";
                    }
                }
                if ($rule->right_question_key && ! $knownKeys->has($rule->right_question_key)) {
                    $problems[] = "قاعدهٔ پرسش {$label} به پرسش ناموجود «{$rule->right_question_key}» اشاره دارد.";
                }
                if ($rule->method === MatchMethod::Matrix && ! $v->type->isChoice() && $v->type !== QuestionType::Boolean) {
                    $problems[] = "جدول هم‌خوانی فقط برای پرسش‌های تک‌انتخابی است ({$label}).";
                }
            }
            if (abs($v->rules->sum('share') - 1) > 0.01 && $v->rules->isNotEmpty()) {
                $problems[] = "مجموع سهم قاعده‌های پرسش {$label} باید ۱ باشد.";
            }
        }

        foreach ($draft->conditions()->with('questionVersion.question')->get() as $c) {
            $target = $c->questionVersion->question->key;
            if (! isset($order[$c->depends_on_question_key]) && ! $this->publishedElsewhere($c->depends_on_question_key)) {
                $problems[] = "شرط نمایش «{$target}» به پرسش «{$c->depends_on_question_key}» وابسته است که منتشر نشده است.";
            } elseif (isset($order[$c->depends_on_question_key], $order[$target]) && $order[$c->depends_on_question_key] >= $order[$target]) {
                $problems[] = "شرط نمایش «{$target}» به پرسشی وابسته است که بعد از آن می‌آید.";
            }
        }

        return array_values(array_unique($problems));
    }

    public function publish(QuestionnaireVersion $draft, ?User $actor = null, ?string $summary = null): QuestionnaireVersion
    {
        $this->assertDraft($draft);
        if ($problems = $this->problems($draft)) {
            throw new InvalidArgumentException(implode("\n", $problems));
        }

        $published = DB::transaction(function () use ($draft, $actor, $summary) {
            $questionnaire = $draft->questionnaire;
            foreach ($questionnaire->versions()->where('status', VersionStatus::Published->value)->get() as $old) {
                $old->update(['status' => VersionStatus::Archived, 'archived_at' => now()]);
            }

            $items = $draft->items()->with(['questionVersion.question', 'questionVersion.options'])->get();
            $draft->update([
                'status' => VersionStatus::Published, 'published_at' => now(), 'published_by' => $actor?->id,
                'change_summary' => $summary ?? $draft->change_summary,
                'content_hash' => hash('sha256', $items->map(fn ($i) => $i->question_version_id.'@'.$i->sort_order)->join(',')),
            ]);
            $questionnaire->update(['current_version_id' => $draft->id]);

            foreach ($items as $item) {
                $v = $item->questionVersion;
                $question = $v->question;
                $question->update([
                    'current_version_id' => $v->id, 'text' => mb_substr($v->title, 0, 300), 'help_text' => $v->description ? mb_substr($v->description, 0, 300) : null,
                    'type' => $v->type->value, 'min' => $v->min, 'max' => $v->max, 'unit' => $v->unit, 'is_required' => $item->isRequired(),
                    'is_active' => true, 'affects_matching' => $v->affects_score, 'is_public' => $v->visibility === Visibility::Public, 'version' => $v->version,
                ]);
                // Answers given under a different meaning must be confirmed again before they count.
                DB::table('member_answers')->where('question_id', $question->id)->where('question_version_id', '!=', $v->id)
                    ->whereIn('question_version_id', QuestionVersion::where('question_id', $question->id)->where('answer_schema_hash', '!=', $v->answer_schema_hash)->select('id'))
                    ->update(['needs_reconfirmation' => true]);
            }

            return $draft;
        });

        $this->rulesets->forget();
        MemberQuestionnaires::bumpEpoch();
        $this->audit->log('questionnaire.published', $published->questionnaire, ['version' => $published->version], $actor);

        return $published;
    }

    public function discardDraft(QuestionnaireVersion $draft, ?User $actor = null): void
    {
        $this->assertDraft($draft);
        DB::transaction(function () use ($draft) {
            $versionIds = $draft->items()->pluck('question_version_id');
            $draft->conditions()->delete();
            $draft->items()->delete();
            $draft->delete();
            // Question versions created only for this draft and never used elsewhere go too.
            foreach (QuestionVersion::whereIn('id', $versionIds)->get() as $v) {
                if (! DB::table('questionnaire_version_items')->where('question_version_id', $v->id)->exists()
                    && ! DB::table('member_answers')->where('question_version_id', $v->id)->exists()
                    && Question::where('current_version_id', $v->id)->doesntExist()) {
                    $v->options()->delete();
                    $v->rules()->delete();
                    $v->delete();
                }
            }
        });
        $this->audit->log('questionnaire.draft_discarded', $draft->questionnaire, ['version' => $draft->version], $actor);
    }

    // ------------------------------------------------------------------------------------------

    private function createVersion(Question $question, array $spec, int $number): QuestionVersion
    {
        $version = QuestionVersion::create($this->versionAttributes($spec) + [
            'question_id' => $question->id, 'version' => $number, 'answer_schema_hash' => str_repeat('0', 64),
        ]);
        $this->writeOptionsAndRules($version, $spec);
        $version->update(['answer_schema_hash' => $this->schemaHash($version->fresh('options'))]);

        return $version->fresh(['options', 'rules']);
    }

    private function versionAttributes(array $spec): array
    {
        $type = QuestionType::from($spec['type']);
        $facets = array_values(array_unique($spec['facets'] ?? ['self']));
        foreach ($facets as $facet) {
            Facet::from($facet);
        }
        $primary = $spec['primary'] ?? (collect(Facet::VALUE_FACETS)->first(fn ($f) => in_array($f, $facets, true)) ?? 'self');
        $strategy = MatchStrategy::from($spec['strategy'] ?? (($spec['rules'] ?? []) === [] ? 'none' : $spec['rules'][0][0]));

        return [
            'title' => $spec['title'], 'topic' => $spec['topic'] ?? null, 'description' => $spec['description'] ?? null,
            'example_text' => $spec['example'] ?? null, 'purpose_text' => $spec['purpose'] ?? null,
            'type' => $type->value, 'facets' => $facets, 'primary_facet' => $primary, 'facet_labels' => $spec['facet_labels'] ?? null,
            'min' => $spec['min'] ?? null, 'max' => $spec['max'] ?? null, 'step' => $spec['step'] ?? null, 'unit' => $spec['unit'] ?? null,
            'min_label' => $spec['min_label'] ?? null, 'max_label' => $spec['max_label'] ?? null, 'max_choices' => $spec['max_choices'] ?? null,
            'is_required' => (bool) ($spec['required'] ?? false),
            'sensitivity' => Sensitivity::from($spec['sensitivity'] ?? 'low')->value,
            'visibility' => Visibility::from($spec['visibility'] ?? 'summary')->value,
            'affects_score' => (bool) ($spec['affects_score'] ?? (($spec['rules'] ?? []) !== [])),
            'dealbreaker_allowed' => (bool) ($spec['dealbreaker'] ?? false),
            'default_importance' => (int) ($spec['importance'] ?? 2), 'weight' => (int) ($spec['weight'] ?? 2),
            'matching_strategy' => $strategy->value, 'complementary_question_key' => $spec['complementary'] ?? null,
        ];
    }

    private function writeOptionsAndRules(QuestionVersion $version, array $spec): void
    {
        foreach (array_values($spec['options'] ?? []) as $i => $option) {
            $version->options()->create([
                'question_id' => $version->question_id, 'value' => $option[0], 'label' => $option[1],
                'ordinal' => $option[2] ?? $i, 'description' => $option[3] ?? null, 'sort_order' => $i, 'is_active' => true,
            ]);
        }
        foreach ($spec['rules'] ?? [] as $rule) {
            $version->rules()->create([
                'strategy' => MatchStrategy::from($rule[0])->value, 'method' => MatchMethod::from($rule[1])->value,
                'left_facet' => $rule[2] ?? 'self', 'right_facet' => $rule[3] ?? 'self', 'right_question_key' => $rule[4] ?? null,
                'params' => $rule[5] ?? null, 'combine' => $rule[6] ?? ($rule[0] === 'constraint' ? 'min' : 'mean'), 'share' => $rule[7] ?? 1,
            ]);
        }
    }

    private function schemaHash(QuestionVersion $version): string
    {
        return QuestionVersion::schemaHash($version->type->value, $version->facets, $version->type === QuestionType::Scale ? $version->min : null,
            $version->type === QuestionType::Scale ? $version->max : null, $version->options->pluck('value')->all());
    }

    /** @return array{0: ?int, 1: ?int} */
    private function domainIds(array $spec): array
    {
        $domainId = isset($spec['domain']) ? QuestionnaireDomain::where('key', $spec['domain'])->value('id') : ($spec['domain_id'] ?? null);
        $subdomainId = null;
        if ($domainId && isset($spec['subdomain'])) {
            $subdomainId = QuestionnaireSubdomain::where(['questionnaire_domain_id' => $domainId, 'key' => $spec['subdomain']])->value('id');
        } elseif (isset($spec['subdomain_id'])) {
            $subdomainId = $spec['subdomain_id'];
        }

        return [$domainId, $subdomainId];
    }

    private function usedElsewhere(int $questionVersionId, int $draftId): bool
    {
        return DB::table('questionnaire_version_items')->where('question_version_id', $questionVersionId)->where('questionnaire_version_id', '!=', $draftId)->exists()
            || DB::table('member_answers')->where('question_version_id', $questionVersionId)->exists();
    }

    private function publishedElsewhere(string $key): bool
    {
        return DB::table('questions as q')->join('questionnaire_version_items as i', 'i.question_version_id', '=', 'q.current_version_id')
            ->join('questionnaire_versions as v', 'v.id', '=', 'i.questionnaire_version_id')
            ->where('q.key', $key)->where('v.status', VersionStatus::Published->value)->exists();
    }

    private function assertDraft(QuestionnaireVersion $version): void
    {
        if (! $version->isDraft()) {
            throw new InvalidArgumentException('not_draft');
        }
    }
}
