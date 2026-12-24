<?php

namespace App\Modules\Matching\Assessment;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Loads members' compiled vectors, rebuilding the ones that are missing or stale (the member's
 * matching data or the ruleset changed). AnswerStore deletes a member's vector on every change.
 */
class VectorRepository
{
    public function __construct(private readonly VectorBuilder $builder, private readonly RulesetRepository $rulesets) {}

    /**
     * @param  list<int>  $userIds
     * @return array<int, array{hidden: array, answers: array, signature: string}>
     */
    public function forUsers(array $userIds): array
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if ($userIds === []) {
            return [];
        }
        $ruleset = $this->rulesets->current();
        $stamps = DB::table('member_profiles')->whereIn('user_id', $userIds)->pluck('matching_updated_at', 'user_id');

        $vectors = [];
        $stale = [];
        foreach (DB::table('member_compatibility_vectors')->whereIn('user_id', $userIds)->get() as $row) {
            if ($row->ruleset_hash === $ruleset->hash && $row->source_stamp === (string) ($stamps[$row->user_id] ?? '')) {
                $vectors[(int) $row->user_id] = json_decode(Crypt::decryptString($row->payload), true) + ['signature' => $row->signature];
            }
        }
        foreach ($userIds as $id) {
            if (! isset($vectors[$id])) {
                $stale[] = $id;
            }
        }

        if ($stale !== []) {
            $now = now();
            $rows = [];
            foreach ($this->builder->build($stale, $ruleset) as $userId => $vector) {
                $json = json_encode($vector, JSON_UNESCAPED_UNICODE);
                $signature = sha1($ruleset->hash.'|'.$json);
                $rows[] = [
                    'user_id' => $userId, 'ruleset_hash' => $ruleset->hash, 'source_stamp' => (string) ($stamps[$userId] ?? ''),
                    'payload' => Crypt::encryptString($json), 'signature' => $signature, 'compiled_at' => $now,
                ];
                $vectors[$userId] = $vector + ['signature' => $signature];
            }
            // One statement per 500 members instead of a read and a write each.
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('member_compatibility_vectors')->upsert($chunk, ['user_id'], ['ruleset_hash', 'source_stamp', 'payload', 'signature', 'compiled_at']);
            }
        }

        return $vectors;
    }

    public function forUser(int $userId): array
    {
        return $this->forUsers([$userId])[$userId];
    }

    public function forget(int $userId): void
    {
        DB::table('member_compatibility_vectors')->where('user_id', $userId)->delete();
    }
}
