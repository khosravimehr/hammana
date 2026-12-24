<?php

namespace App\Modules\Matching\Services;

use App\Modules\Matching\Assessment\RulesetRepository;
use App\Modules\Matching\Assessment\VectorRepository;
use App\Modules\Matching\Support\MatchProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Bulk-loads MatchProfiles: a handful of queries regardless of how many members. */
class MatchingDataLoader
{
    public function __construct(
        private readonly VectorRepository $vectors,
        private readonly RulesetRepository $rulesets,
    ) {}

    /**
     * @param  list<int>  $userIds
     * @param  list<string>  $sources  only these sources are loaded
     * @return array<int, MatchProfile> keyed by user id
     */
    public function load(array $userIds, array $sources): array
    {
        if ($userIds === []) {
            return [];
        }

        $values = array_fill_keys($userIds, []);
        $attributeKeys = $this->keys($sources, 'attribute:');
        $questionKeys = $this->keys($sources, 'question:');

        $profiles = DB::table('member_profiles')->whereIn('user_id', $userIds)
            ->get(['user_id', 'birth_date', 'height_cm', 'education', 'marital_status', 'province_id', 'city_id']);
        $now = CarbonImmutable::now();

        foreach ($profiles as $p) {
            $values[$p->user_id] += [
                'profile:age' => $p->birth_date ? (int) floor(CarbonImmutable::parse($p->birth_date)->diffInYears($now, true)) : null,
                'profile:height_cm' => $p->height_cm !== null ? (int) $p->height_cm : null,
                'profile:education' => $p->education,
                'profile:marital_status' => $p->marital_status,
                'profile:province_id' => $p->province_id !== null ? (int) $p->province_id : null,
                'profile:city_id' => $p->city_id !== null ? (int) $p->city_id : null,
            ];
        }

        if ($attributeKeys !== []) {
            // Ids first, then the (user_id, attribute_id) unique index: joining by key made MySQL
            // scan every value of those attributes (docs/PERFORMANCE.md).
            $attributeIds = DB::table('profile_attributes')->whereIn('key', $attributeKeys)->where('is_active', true)->pluck('key', 'id');
            $rows = $attributeIds->isEmpty() ? [] : DB::table('profile_attribute_values')
                ->whereIn('user_id', $userIds)->whereIn('profile_attribute_id', $attributeIds->keys()->all())
                ->get(['user_id', 'profile_attribute_id', 'value']);
            foreach ($rows as $r) {
                $values[$r->user_id]['attribute:'.$attributeIds[$r->profile_attribute_id]] = json_decode($r->value, true);
            }
        }

        if ($questionKeys !== []) {
            // Answers are encrypted at rest: read the primary facet from the compiled vectors.
            $ruleset = $this->rulesets->current();
            $short = ['self' => 's', 'preference' => 'p', 'expectation' => 'e'];
            foreach ($this->vectors->forUsers($userIds) as $userId => $vector) {
                foreach ($questionKeys as $key) {
                    $facet = $short[$ruleset->question($key)['primary'] ?? 'self'] ?? 's';
                    $answer = $vector['answers'][$key] ?? null;
                    if ($answer !== null && empty($answer['r']) && isset($answer[$facet])) {
                        $values[$userId]['question:'.$key] = $answer[$facet];
                    }
                }
            }
        }

        $result = [];
        foreach ($values as $userId => $v) {
            $result[$userId] = new MatchProfile($userId, $v);
        }

        return $result;
    }

    /** @return list<string> */
    private function keys(array $sources, string $prefix): array
    {
        return array_values(array_unique(array_map(
            fn ($s) => substr($s, strlen($prefix)),
            array_filter($sources, fn ($s) => str_starts_with($s, $prefix)),
        )));
    }
}
