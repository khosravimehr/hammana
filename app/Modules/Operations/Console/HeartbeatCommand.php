<?php

namespace App\Modules\Operations\Console;

use App\Modules\Operations\Jobs\QueueHeartbeat;
use App\Modules\Operations\Services\HealthService;
use Illuminate\Console\Command;

class HeartbeatCommand extends Command
{
    protected $signature = 'zaryab:heartbeat';

    protected $description = 'Record that the scheduler ran and queue a job that proves a worker is running (scheduled every minute)';

    public function handle(HealthService $health): int
    {
        $health->beat(HealthService::SCHEDULER_KEY);
        QueueHeartbeat::dispatch();

        return self::SUCCESS;
    }
}
