<?php

namespace App\Modules\Operations\Console;

use App\Modules\Operations\Services\HealthService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class HealthCommand extends Command
{
    protected $signature = 'zaryab:health {--quiet-ok : Print nothing when everything is healthy (for cron with MAILTO)}';

    protected $description = 'Check database, cache, storage, scheduler and queue heartbeats, backlog and disk space';

    public function handle(HealthService $health): int
    {
        $rows = $health->checks();
        $healthy = $health->healthy($rows);

        if (! $healthy) {
            Log::critical('Health check failed', ['checks' => collect($rows)->where('status', 'fail')->pluck('check')->all()]);
        }

        if (! ($healthy && $this->option('quiet-ok'))) {
            $this->table(['Check', 'Status', 'Detail'], array_map(fn ($r) => [$r['check'], strtoupper($r['status']), $r['detail']], $rows));
        }

        return $healthy ? self::SUCCESS : self::FAILURE;
    }
}
