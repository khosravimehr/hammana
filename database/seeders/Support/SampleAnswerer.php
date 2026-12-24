<?php

namespace Database\Seeders\Support;

use App\Models\User;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Questionnaires\Models\MemberAnswer;
use App\Modules\Questionnaires\Models\MemberSensitiveConsent;
use App\Modules\Questionnaires\Models\Question;
use App\Modules\Questionnaires\Models\QuestionnaireDomain;
use App\Modules\Questionnaires\Services\MemberBank;
use App\Modules\Questionnaires\Services\ProgressService;
use App\Modules\Questionnaires\Support\ConditionEvaluator;
use RuntimeException;

/**
 * Development only: plausible questionnaire answers for demo members, deterministic per seed.
 * Answers already given are kept. Sensitive domains are answered only by members who consent
 * (about half of them, also deterministic).
 */
class SampleAnswerer
{
    /** Phase 3 keys used by older demo data → their successors. */
    private const LEGACY = ['wants_children' => 'children.want', 'work_after_marriage' => 'career.spouse_work', 'relocation' => 'residence.relocate_city'];

    public function __construct(private readonly MemberBank $bank, private readonly ProgressService $progress) {}

    /** Stores the given answers as primary-facet values (question key => value). */
    public function set(User $user, array $answers): void
    {
        $this->guard();
        foreach ($answers as $key => $value) {
            $payload = match ($key) {
                'wants_children' => match ($value) {
                    'yes' => ['self' => 'yes'], 'no' => ['self' => 'no'], default => ['undecided' => true]
                },
                'work_after_marriage' => ['self' => 'full_time', 'expectation' => $value === 'prefer_not' ? ['not_working', 'part_time'] : ['full_time', 'part_time', 'depends', 'not_working']],
                default => null,
            };
            $question = Question::with('currentVersion')->where('key', self::LEGACY[$key] ?? $key)->first();
            if ($question === null || $question->currentVersion === null) {
                continue;
            }
            $payload ??= [$question->currentVersion->primary_facet => $value];
            $this->store($user, $question, $payload);
        }
        MemberProfile::touchMatching($user->id);
    }

    /** Answers about $coverage of the remaining questions with plausible values. */
    public function fill(User $user, int $seed, float $coverage = 0.85, array $overrides = []): void
    {
        $this->guard();
        mt_srand($seed);
        $consentsSensitive = mt_rand(0, 1) === 1;
        if ($consentsSensitive) {
            foreach (QuestionnaireDomain::where('default_sensitivity', 'high')->get() as $domain) {
                MemberSensitiveConsent::firstOrCreate(['user_id' => $user->id, 'questionnaire_domain_id' => $domain->id], ['consented_at' => now()]);
            }
        }

        $answers = $this->bank->answers($user);
        $payloads = array_map(fn ($a) => $a['payload'], $answers);
        foreach ($this->bank->publishedVersions() as $version) {
            foreach ($this->bank->items($version) as $item) {
                $key = $item['key'];
                $v = $item['version'];
                if (isset($overrides[$key])) {
                    $this->store($user, $v->question, $overrides[$key]);
                    $payloads[$key] = $overrides[$key];

                    continue;
                }
                if (isset($payloads[$key]) || $v->type->isFreeText() || $v->type->value === 'date' || str_starts_with($key, 'pref_')) {
                    continue;
                }
                if (! ConditionEvaluator::visible($item['conditions'], $payloads)) {
                    continue;
                }
                $sensitive = $v->sensitivity->value === 'high' || $v->question->domain?->default_sensitivity->value === 'high';
                if (($sensitive && ! $consentsSensitive) || (! $item['required'] && mt_rand(1, 100) > $coverage * 100)) {
                    continue;
                }
                $payload = $overrides[$key] ?? $this->payloadFor($v);
                if ($payload === null) {
                    continue;
                }
                $this->store($user, $v->question, $payload);
                $payloads[$key] = $payload;
            }
        }
        MemberProfile::touchMatching($user->id);
        $this->progress->refreshAll($user);
    }

    private function payloadFor($v): ?array
    {
        $options = array_keys($v->optionMap());
        $pick = fn () => $options[mt_rand(0, count($options) - 1)];
        $value = match ($v->type->value) {
            'single', 'select', 'scenario' => $options === [] ? null : $pick(),
            'multiple' => $options === [] ? null : (function () use ($options, $v) {
                shuffle($options);

                return array_slice($options, 0, mt_rand(1, max(1, min($v->max_choices ?? 3, 3))));
            })(),
            'ranking' => (function () use ($options) {
                shuffle($options);

                return $options;
            })(),
            'boolean' => (bool) mt_rand(0, 1),
            'scale' => mt_rand($v->min ?? 1, $v->max ?? 5),
            'number' => $v->unit === 'درصد' ? 10 * mt_rand(3, 7) : mt_rand((int) ($v->min ?? 0), (int) min($v->max ?? 60, 60)),
            default => null,
        };
        if ($value === null) {
            return null;
        }

        $payload = [$v->primary_facet => $value];
        foreach ($v->valueFacets() as $facet) {
            if ($facet->value === $v->primary_facet) {
                continue;
            }
            $payload[$facet->value] = match (true) {
                $facet->value !== 'expectation' => $value,
                $v->type->hasOptions() => array_values(array_unique(array_filter([is_array($value) ? null : $value, $pick(), mt_rand(0, 1) ? $pick() : null]))),
                default => ['min' => max((int) ($v->min ?? 0), (is_numeric($value) ? (int) $value : 0) - 2), 'max' => min((int) ($v->max ?? 100), (is_numeric($value) ? (int) $value : 0) + 2)],
            };
        }
        if ($v->hasFacet('importance')) {
            $payload['importance'] = mt_rand(1, 3);
        }
        if ($v->hasFacet('flexibility')) {
            $payload['flexibility'] = mt_rand(0, 2);
        }
        if ($v->hasFacet('confidence')) {
            $payload['confidence'] = mt_rand(2, 3);
        }

        return $payload;
    }

    private function store(User $user, Question $question, array $payload): void
    {
        MemberAnswer::updateOrCreate(['user_id' => $user->id, 'question_id' => $question->id], [
            'question_version_id' => $question->current_version_id, 'payload' => $payload, 'revision' => 1,
            'needs_reconfirmation' => false, 'answered_at' => now(),
        ]);
    }

    private function guard(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Sample answers are for development only.');
        }
    }
}
