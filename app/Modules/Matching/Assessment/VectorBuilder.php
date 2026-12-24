<?php

namespace App\Modules\Matching\Assessment;

use App\Modules\Questionnaires\Support\ConditionEvaluator;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Compiles members' answers against a Ruleset into compact vectors:
 *   hidden:  [key => true]   questions of the ruleset whose conditions do not hold for the member
 *            (everything else in the ruleset was shown to the member)
 *   answers: [key => [s, p, e, i, f, c, u, d, r]]
 *            self, preference, expectation, importance, flexibility, confidence,
 *            undecided, declined, needs reconfirmation (answered under a different meaning)
 * Text answers and explanations are never copied into a vector.
 */
class VectorBuilder
{
    /**
     * @param  list<int>  $userIds
     * @return array<int, array{hidden: array<string, bool>, answers: array<string, array>}>
     */
    public function build(array $userIds, Ruleset $ruleset): array
    {
        $vectors = array_fill_keys($userIds, ['hidden' => [], 'answers' => []]);
        if ($userIds === []) {
            return $vectors;
        }

        $keys = DB::table('questions')->pluck('key', 'id');
        $schemaHashes = DB::table('question_versions')->pluck('answer_schema_hash', 'id');
        $payloads = array_fill_keys($userIds, []);
        $meta = [];

        foreach (DB::table('member_answers')->whereIn('user_id', $userIds)
            ->get(['user_id', 'question_id', 'question_version_id', 'payload', 'needs_reconfirmation']) as $row) {
            $key = $keys[$row->question_id] ?? null;
            if ($key === null) {
                continue;
            }
            $payloads[$row->user_id][$key] = json_decode(Crypt::decryptString($row->payload), true) ?: [];
            $meta[$row->user_id][$key] = [$row->question_version_id, (bool) $row->needs_reconfirmation];
        }

        foreach ($userIds as $userId) {
            $answers = $payloads[$userId];
            foreach ($ruleset->questions as $key => $q) {
                if ($q['conditions'] !== [] && ! ConditionEvaluator::visible($q['conditions'], $answers)) {
                    $vectors[$userId]['hidden'][$key] = true;

                    continue;
                }

                if (! isset($answers[$key]) || $q['type'] === 'text' || $q['type'] === 'longtext') {
                    continue;
                }
                $p = $answers[$key];
                [$versionId, $reconfirm] = $meta[$userId][$key];
                $stale = $reconfirm || ($versionId !== null && ($schemaHashes[$versionId] ?? null) !== $q['schema_hash']);

                $vectors[$userId]['answers'][$key] = array_filter([
                    's' => $p['self'] ?? null, 'p' => $p['preference'] ?? null, 'e' => $p['expectation'] ?? null,
                    'i' => isset($p['importance']) ? (int) $p['importance'] : null,
                    'f' => isset($p['flexibility']) ? (int) $p['flexibility'] : null,
                    'c' => isset($p['confidence']) ? (int) $p['confidence'] : null,
                    'u' => ! empty($p['undecided']) ?: null, 'd' => ! empty($p['declined']) ?: null, 'r' => $stale ?: null,
                ], fn ($v) => $v !== null && $v !== '' && $v !== []);
            }
            ksort($vectors[$userId]['hidden']);
            ksort($vectors[$userId]['answers']);
        }

        return $vectors;
    }
}
