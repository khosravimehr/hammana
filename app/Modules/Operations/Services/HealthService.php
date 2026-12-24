<?php

namespace App\Modules\Operations\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runtime health: is the app able to serve members right now? Used by the /up endpoint
 * (external uptime monitor), `zaryab:health` (cron alerting) and `zaryab:doctor`.
 * Results never contain personal data: only check names, states and short reasons.
 */
class HealthService
{
    public const SCHEDULER_KEY = 'ops:heartbeat:scheduler';

    public const QUEUE_KEY = 'ops:heartbeat:queue';

    /**
     * @return list<array{check: string, status: 'ok'|'warn'|'fail', detail: string}>
     */
    public function checks(): array
    {
        $rows = [$this->database(), $this->cache(), $this->storage()];

        if ($this->expectWorkers()) {
            $rows[] = $this->heartbeat('scheduler', self::SCHEDULER_KEY, (int) config('zaryab.ops.heartbeat_max_age.scheduler'));
            $rows[] = $this->heartbeat('queue worker', self::QUEUE_KEY, (int) config('zaryab.ops.heartbeat_max_age.queue'));
        }

        $rows[] = $this->queueBacklog();
        $rows[] = $this->failedJobs();
        $rows[] = $this->disk();

        return $rows;
    }

    /** True when every check is ok or only warns. */
    public function healthy(?array $rows = null): bool
    {
        return collect($rows ?? $this->checks())->every(fn ($r) => $r['status'] !== 'fail');
    }

    public function expectWorkers(): bool
    {
        return (bool) config('zaryab.ops.expect_workers');
    }

    public function beat(string $key): void
    {
        Cache::forever($key, now()->getTimestamp());
    }

    private function database(): array
    {
        try {
            $started = microtime(true);
            DB::select('select 1');

            return $this->row('database', 'ok', round((microtime(true) - $started) * 1000, 1).' ms');
        } catch (Throwable $e) {
            return $this->row('database', 'fail', 'unreachable ('.class_basename($e).')');
        }
    }

    private function cache(): array
    {
        try {
            // A key per probe: concurrent checks must not overwrite each other's value.
            $token = bin2hex(random_bytes(8));
            $key = 'ops:health:probe:'.$token;
            Cache::put($key, $token, 60);
            $read = Cache::get($key);
            Cache::forget($key);

            return $read === $token
                ? $this->row('cache', 'ok', (string) config('cache.default'))
                : $this->row('cache', 'fail', 'value not returned');
        } catch (Throwable $e) {
            return $this->row('cache', 'fail', 'unavailable ('.class_basename($e).')');
        }
    }

    private function storage(): array
    {
        $photos = (string) config('filesystems.disks.'.config('zaryab.photos.disk').'.root', storage_path('app/photos'));
        foreach ([storage_path('framework/cache'), storage_path('framework/sessions'), storage_path('framework/views'), storage_path('logs'), $photos] as $dir) {
            if (! is_dir($dir)) {
                @mkdir($dir, 0750, true);   // the photo disk is created on first upload otherwise
            }
            if (! is_dir($dir) || ! is_writable($dir)) {
                return $this->row('storage', 'fail', 'not writable: '.str_replace(base_path().DIRECTORY_SEPARATOR, '', $dir));
            }
        }

        return $this->row('storage', 'ok', 'writable');
    }

    private function heartbeat(string $name, string $key, int $maxAge): array
    {
        try {
            $at = Cache::get($key);
        } catch (Throwable) {
            $at = null;
        }
        if ($at === null) {
            return $this->row($name, 'fail', 'no heartbeat recorded yet');
        }
        $age = now()->getTimestamp() - (int) $at;

        return $age <= $maxAge
            ? $this->row($name, 'ok', "last beat {$age}s ago")
            : $this->row($name, 'fail', "last beat {$age}s ago (limit {$maxAge}s)");
    }

    private function queueBacklog(): array
    {
        if (config('queue.default') !== 'database') {
            return $this->row('queue backlog', 'ok', 'driver '.config('queue.default'));
        }
        try {
            $count = DB::table('jobs')->whereNull('reserved_at')->count();
            $oldest = DB::table('jobs')->whereNull('reserved_at')->min('available_at');
        } catch (Throwable $e) {
            return $this->row('queue backlog', 'fail', 'jobs table unavailable ('.class_basename($e).')');
        }
        $wait = $oldest ? max(0, now()->getTimestamp() - (int) $oldest) : 0;
        $limit = (int) config('zaryab.ops.queue_backlog_max_seconds');

        return $wait > $limit
            ? $this->row('queue backlog', 'fail', "{$count} waiting, oldest {$wait}s (limit {$limit}s)")
            : $this->row('queue backlog', 'ok', "{$count} waiting".($count ? ", oldest {$wait}s" : ''));
    }

    private function failedJobs(): array
    {
        try {
            $recent = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
        } catch (Throwable) {
            return $this->row('failed jobs', 'warn', 'failed_jobs table unavailable');
        }

        return $recent > 0
            ? $this->row('failed jobs', 'warn', "{$recent} in the last 24 h (php artisan queue:failed)")
            : $this->row('failed jobs', 'ok', 'none in the last 24 h');
    }

    private function disk(): array
    {
        $free = @disk_free_space(storage_path());
        if ($free === false) {
            return $this->row('disk space', 'warn', 'unknown');
        }
        $freeMb = (int) floor($free / 1048576);
        $min = (int) config('zaryab.ops.min_free_disk_mb');

        return $freeMb < $min
            ? $this->row('disk space', 'fail', "{$freeMb} MB free (minimum {$min} MB)")
            : $this->row('disk space', 'ok', "{$freeMb} MB free");
    }

    /** @return array{check: string, status: 'ok'|'warn'|'fail', detail: string} */
    private function row(string $check, string $status, string $detail): array
    {
        return ['check' => $check, 'status' => $status, 'detail' => $detail];
    }
}
