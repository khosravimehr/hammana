<?php

namespace App\Modules\Operations\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Data retention (ARCHITECTURE §8.66): deletes rows that are no longer needed, in small
 * batches so no table is locked for long. Ledgers, audit logs, consents and histories
 * are never pruned. Retention periods are admin settings (group "retention").
 */
class PruneService
{
    private const BATCH = 2000;

    /** @return array<string, int> rows deleted per data set */
    public function run(): array
    {
        $now = now();

        return [
            // OTP rows hold the mobile number; rate limits only look back one hour.
            'otp_codes' => $this->delete(DB::table('otp_codes')->where('created_at', '<', $now->copy()->subDays((int) setting('retention.otp_days')))),
            // SMS log: masked number and template text only, kept for support questions.
            'sms_messages' => $this->delete(DB::table('sms_messages')->where('created_at', '<', $now->copy()->subDays((int) setting('retention.sms_days')))),
            // Read notifications; unread ones stay until read.
            'notifications' => $this->delete(DB::table('notifications')->whereNotNull('read_at')->where('read_at', '<', $now->copy()->subDays((int) setting('retention.notifications_days')))),
            // Compatibility cache rows not recomputed recently (recomputed on demand).
            'compatibility_results' => $this->delete(DB::table('compatibility_results')->where('computed_at', '<', $now->copy()->subDays((int) setting('retention.compatibility_days')))),
            'failed_jobs' => $this->delete(DB::table('failed_jobs')->where('failed_at', '<', $now->copy()->subDays((int) setting('retention.failed_jobs_days')))),
            // Database cache store: expired rows are otherwise only removed when read again.
            'cache' => $this->delete(DB::table(config('cache.stores.database.table') ?: 'cache')->where('expiration', '<', $now->getTimestamp())),
            'cache_locks' => $this->delete(DB::table(config('cache.stores.database.lock_table') ?: 'cache_locks')->where('expiration', '<', $now->getTimestamp())),
            'sessions' => $this->delete(DB::table(config('session.table') ?: 'sessions')->where('last_activity', '<', $now->copy()->subMinutes((int) config('session.lifetime'))->getTimestamp())),
        ];
    }

    private function delete(Builder $query): int
    {
        $total = 0;
        do {
            // Delete by primary key batches: portable and avoids a long table lock.
            $keys = (clone $query)->limit(self::BATCH)->pluck($this->key($query));
            $deleted = $keys->isEmpty() ? 0 : DB::table($query->from)->whereIn($this->key($query), $keys->all())->delete();
            $total += $deleted;
        } while ($deleted === self::BATCH);

        return $total;
    }

    private function key(Builder $query): string
    {
        return match ($query->from) {
            config('cache.stores.database.table') ?: 'cache', config('cache.stores.database.lock_table') ?: 'cache_locks' => 'key',
            default => 'id',
        };
    }
}
