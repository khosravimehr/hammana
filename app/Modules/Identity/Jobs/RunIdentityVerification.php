<?php

namespace App\Modules\Identity\Jobs;

use App\Modules\Identity\Services\IdentityVerificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Runs one provider check. The payload holds only ids: the national ID is read
 * (and decrypted) inside the worker. Provider retries are scheduled by
 * IdentityVerificationService::retryDue(), so the job itself runs once.
 */
class RunIdentityVerification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(
        public readonly int $verificationId,
        public readonly string $trigger,
        public readonly ?int $actorId = null,
        public readonly ?string $requestKey = null,
    ) {}

    public function handle(IdentityVerificationService $service): void
    {
        $service->process($this->verificationId, $this->trigger, $this->actorId, $this->requestKey ?? null);
    }
}
