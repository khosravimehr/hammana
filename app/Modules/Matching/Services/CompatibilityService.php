<?php

namespace App\Modules\Matching\Services;

use App\Models\User;
use App\Modules\Matching\Assessment\AssessmentService;
use App\Modules\Matching\Contracts\CompatibilityAdvisor;
use App\Modules\Matching\Models\MatchingRule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pair compatibility with a persistent cache (compatibility_results). A cached row is
 * valid while its signature matches: the rules version plus both members'
 * matching_updated_at. Results are internal; see presentation() for what members see.
 */
class CompatibilityService
{
    /** @var Collection<int, MatchingRule>|null */
    private ?Collection $rules = null;

    public function __construct(
        private readonly CompatibilityEngine $engine,
        private readonly MatchingDataLoader $loader,
        private readonly CompatibilityAdvisor $advisor,
        private readonly AssessmentService $assessment,
    ) {}

    /** @return Collection<int, MatchingRule> */
    public function rules(): Collection
    {
        return $this->rules ??= MatchingRule::where('is_active', true)->orderBy('id')->get();
    }

    public function forgetRules(): void
    {
        $this->rules = null;
    }

    public function rulesVersion(): string
    {
        return sha1($this->rules()->map(fn ($r) => $r->id.'@'.$r->updated_at?->timestamp)->join(','));
    }

    /**
     * @param  list<int>  $candidateIds
     *                                   'mandatory_ok' combines the profile rules with the questionnaire deal breakers: false when
     *                                   either excludes the pair. 'assessment' is the multi-dimensional result (status and score).
     * @return array<int, array{score: ?int, mandatory_ok: bool, hard_incompatible: bool, assessment: array{status: ?string, score: ?int}, factors: list<array{rule: int, s: float, w: int}>}>
     */
    public function forCandidates(User $viewer, array $candidateIds): array
    {
        if ($candidateIds === []) {
            return [];
        }

        $stamps = DB::table('member_profiles')->whereIn('user_id', [$viewer->id, ...$candidateIds])->pluck('matching_updated_at', 'user_id');
        $version = $this->rulesVersion().'|'.$this->assessment->rulesetHash();
        $signature = fn (int $id) => sha1($version.'|'.($stamps[$viewer->id] ?? '').'|'.($stamps[$id] ?? ''));

        $results = [];
        $cached = DB::table('compatibility_results')->where('user_id', $viewer->id)->whereIn('candidate_id', $candidateIds)
            ->get(['candidate_id', 'score', 'mandatory_ok', 'hard_incompatible', 'assessment_status', 'assessment_score', 'factors', 'signature']);
        foreach ($cached as $row) {
            if ($row->signature === $signature((int) $row->candidate_id)) {
                $results[(int) $row->candidate_id] = [
                    'score' => $row->score === null ? null : (int) $row->score,
                    'mandatory_ok' => (bool) $row->mandatory_ok && ! $row->hard_incompatible,
                    'hard_incompatible' => (bool) $row->hard_incompatible,
                    'assessment' => ['status' => $row->assessment_status, 'score' => $row->assessment_score === null ? null : (int) $row->assessment_score],
                    'factors' => json_decode($row->factors, true),
                ];
            }
        }

        $stale = array_values(array_diff($candidateIds, array_keys($results)));
        if ($stale !== []) {
            $sources = $this->rules()->flatMap(fn ($r) => [$r->left_source, $r->right_source])->unique()->values()->all();
            $profiles = $this->loader->load([$viewer->id, ...$stale], $sources);
            $compiled = $this->engine->compile($this->rules());
            $assessments = $this->assessment->summaries($viewer->id, $stale);
            $rows = [];

            foreach ($stale as $id) {
                $pair = $this->engine->pair($compiled, $profiles[$viewer->id], $profiles[$id]);
                $a = $assessments[$id];
                $results[$id] = $pair + ['hard_incompatible' => $a['hard'], 'assessment' => ['status' => $a['status'], 'score' => $a['score']]];
                $results[$id]['mandatory_ok'] = $pair['mandatory_ok'] && ! $a['hard'];
                $rows[] = [
                    'user_id' => $viewer->id, 'candidate_id' => $id, 'score' => $pair['score'],
                    'mandatory_ok' => $pair['mandatory_ok'], 'hard_incompatible' => $a['hard'],
                    'assessment_status' => $a['status'], 'assessment_score' => $a['score'], 'factors' => json_encode($pair['factors']),
                    'signature' => $signature($id), 'computed_at' => now(),
                ];
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('compatibility_results')->upsert($chunk, ['user_id', 'candidate_id'], ['score', 'mandatory_ok', 'hard_incompatible', 'assessment_status', 'assessment_score', 'factors', 'signature', 'computed_at']);
            }
        }

        return $results;
    }

    /** @return array{score: ?int, mandatory_ok: bool, factors: list<array{rule: int, s: float, w: int}>} */
    public function forPair(User $viewer, User $candidate): array
    {
        return $this->forCandidates($viewer, [$candidate->id])[$candidate->id];
    }

    /**
     * What a member may see: a band and plain-language factors, never the number.
     *
     * @param  array{score: ?int, factors: list<array{rule: int, s: float, w: int}>}  $result
     * @return array{band: ?string, tone: string, strengths: list<string>, differences: list<string>}
     */
    public function presentation(array $result): array
    {
        $rules = $this->rules()->keyBy('id');
        $factors = collect($result['factors'])
            ->filter(fn ($f) => $rules->has($f['rule']))
            ->map(fn ($f) => [
                'name' => $rules[$f['rule']]->name,
                'explanation' => $rules[$f['rule']]->explanation,
                'strength' => (float) $f['s'],
                'weight' => (int) $f['w'],
                // Same value on both sides (e.g. both answered "wants children"): a difference
                // only says the views differ. Preference-vs-trait differences could reveal that
                // someone's private preference excludes the viewer, so they are never listed.
                'symmetric' => $rules[$f['rule']]->left_source === $rules[$f['rule']]->right_source,
            ])->values()->all();

        $explained = $this->advisor->explain($factors);

        [$band, $tone] = match (true) {
            $result['score'] === null => [null, 'neutral'],
            $result['score'] >= 75 => ['هم‌خوانی زیاد', 'success'],
            $result['score'] >= 50 => ['هم‌خوانی خوب', 'brand'],
            default => ['هم‌خوانی کم', 'neutral'],
        };

        return ['band' => $band, 'tone' => $tone, ...$explained];
    }
}
