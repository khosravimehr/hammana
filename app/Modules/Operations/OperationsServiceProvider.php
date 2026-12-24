<?php

namespace App\Modules\Operations;

use App\Modules\Operations\Console\BenchmarkCommand;
use App\Modules\Operations\Console\DoctorCommand;
use App\Modules\Operations\Console\HealthCommand;
use App\Modules\Operations\Console\HeartbeatCommand;
use App\Modules\Operations\Console\PerfSeedCommand;
use App\Modules\Operations\Console\PruneCommand;
use App\Modules\Operations\Services\HealthService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

/** Phase 8: health checks, readiness review, retention pruning and performance tooling. */
class OperationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Nginx on the same host by default; add a CDN's ranges with TRUSTED_PROXIES.
        TrustProxies::at(array_values(array_filter(array_map('trim', explode(',', (string) config('zaryab.ops.trusted_proxies'))))));

        // GET /up (external uptime monitor): 500 when a check fails. Only check names are
        // shown; the result is cached briefly so the public endpoint stays cheap.
        Event::listen(DiagnosingHealth::class, function () {
            $failed = $this->failedChecks();
            if ($failed !== []) {
                throw new RuntimeException('Health check failed: '.implode(', ', $failed));
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([DoctorCommand::class, HealthCommand::class, HeartbeatCommand::class, PruneCommand::class, PerfSeedCommand::class, BenchmarkCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('zaryab:heartbeat')->everyMinute()->onOneServer();
            $schedule->command('zaryab:prune')->dailyAt('04:00')->withoutOverlapping()->onOneServer();
        });
    }

    /** @return list<string> */
    private function failedChecks(): array
    {
        try {
            return Cache::remember('ops:up', 15, fn () => collect(app(HealthService::class)->checks())->where('status', 'fail')->pluck('check')->values()->all());
        } catch (\Throwable) {
            // The cache itself may be the problem (database cache store): check directly.
            return collect(app(HealthService::class)->checks())->where('status', 'fail')->pluck('check')->values()->all();
        }
    }
}
