<?php

namespace App\Modules\Questionnaires\Services;

use App\Modules\Matching\Assessment\RulesetRepository;
use App\Modules\Questionnaires\Enums\Sensitivity;
use App\Modules\Questionnaires\Models\QuestionnaireDomain;
use App\Modules\Questionnaires\Models\QuestionVersion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Aggregate questionnaire reports for administrators. Never per member: any figure based on
 * fewer than MIN_GROUP members is withheld, and sensitive questions get no answer breakdown.
 * Answers are encrypted, so the report decrypts in batches and is cached for an hour.
 */
class AssessmentReports
{
    public const MIN_GROUP = 10;

    public function __construct(private readonly RulesetRepository $rulesets) {}

    public function build(bool $fresh = false): array
    {
        $key = 'compat:reports:'.$this->rulesets->hash();
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, 3600, fn () => $this->compute() + ['generated_at' => now()->toIso8601String()]);
    }

    private function compute(): array
    {
        $ruleset = $this->rulesets->current();

        // Progress per questionnaire (published versions).
        $progress = DB::table('member_questionnaire_progress as p')
            ->join('questionnaire_versions as v', 'v.id', '=', 'p.questionnaire_version_id')
            ->join('questionnaires as q', 'q.id', '=', 'v.questionnaire_id')
            ->where('v.status', 'published')
            ->groupBy('q.id', 'q.title', 'q.kind')
            ->selectRaw("q.id, q.title, q.kind, SUM(CASE WHEN p.status <> 'not_started' THEN 1 ELSE 0 END) as started, SUM(CASE WHEN p.status = 'completed' THEN 1 ELSE 0 END) as completed")
            ->orderByRaw("CASE WHEN q.kind = 'basic' THEN 0 ELSE 1 END")->orderBy('q.id')
            ->get()
            ->map(fn ($r) => ['title' => $r->title, 'started' => $this->k((int) $r->started), 'completed' => $this->k((int) $r->completed)])->all();

        // Answer breakdowns and deal-breaker usage, from the encrypted payloads.
        $byId = [];
        foreach ($ruleset->questions as $key => $q) {
            $byId[$q['id']] = $key;
        }
        $versions = QuestionVersion::with('options')->whereIn('id', array_column($ruleset->questions, 'version_id'))->get()->keyBy('question_id');
        $counts = $dealBreakers = $totals = [];
        DB::table('member_answers')->where('needs_reconfirmation', false)->whereIn('question_id', array_keys($byId))
            ->orderBy('id')->select(['id', 'question_id', 'payload'])
            ->chunkById(2000, function ($rows) use (&$counts, &$dealBreakers, &$totals, $versions) {
                foreach ($rows as $row) {
                    $payload = json_decode(Crypt::decryptString($row->payload), true) ?: [];
                    $v = $versions[$row->question_id] ?? null;
                    if ($v === null) {
                        continue;
                    }
                    $totals[$row->question_id] = ($totals[$row->question_id] ?? 0) + 1;
                    if ((int) ($payload['importance'] ?? 0) === 4) {
                        $dealBreakers[$row->question_id] = ($dealBreakers[$row->question_id] ?? 0) + 1;
                    }
                    $value = $payload[$v->primary_facet] ?? null;
                    if ($v->sensitivity !== Sensitivity::High && $v->type->isChoice() && is_scalar($value)) {
                        $counts[$row->question_id][(string) $value] = ($counts[$row->question_id][(string) $value] ?? 0) + 1;
                    }
                }
            });

        $domains = QuestionnaireDomain::ordered()->get()->keyBy('id');
        $questions = [];
        foreach ($versions as $questionId => $v) {
            $total = $totals[$questionId] ?? 0;
            $breakdown = [];
            if ($total >= self::MIN_GROUP && isset($counts[$questionId])) {
                foreach ($v->options as $option) {
                    $n = $counts[$questionId][$option->value] ?? 0;
                    $breakdown[] = ['label' => $option->label, 'percent' => $n >= self::MIN_GROUP ? (int) round(100 * $n / $total) : null];
                }
            }
            $questions[] = [
                'title' => $v->title, 'domain' => $domains->get($ruleset->questions[$byId[$questionId]]['domain'] ?? 0)?->title ?? '—',
                'answers' => $this->k($total), 'deal_breakers' => $this->k($dealBreakers[$questionId] ?? 0),
                'breakdown' => $breakdown, 'sensitive' => $v->sensitivity === Sensitivity::High,
            ];
        }

        $calculations = DB::table('compatibility_calculations')->whereNull('superseded_at')
            ->groupBy('status')->selectRaw('status, COUNT(*) as c')->pluck('c', 'status')->map(fn ($n) => (int) $n)->all();

        return [
            'questionnaires' => $progress,
            'questions' => $questions,
            'calculations' => $calculations,
            'ruleset_hash' => substr($ruleset->hash, 0, 12),
            'scoring_version' => $ruleset->scoringVersion,
        ];
    }

    /** A count, or null when it is too small to show without identifying people. */
    private function k(int $n): ?int
    {
        return $n >= self::MIN_GROUP ? $n : null;
    }
}
