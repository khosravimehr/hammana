<?php

namespace App\Modules\Operations\Jobs;

use App\Modules\Operations\Services\HealthService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Proves a queue worker is running: the scheduler dispatches it, a worker records the beat. */
class QueueHeartbeat implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function handle(HealthService $health): void
    {
        $health->beat(HealthService::QUEUE_KEY);
    }
}
