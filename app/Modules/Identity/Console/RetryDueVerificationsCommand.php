<?php

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Services\IdentityVerificationService;
use Illuminate\Console\Command;

class RetryDueVerificationsCommand extends Command
{
    protected $signature = 'identity:retry-due';

    protected $description = 'Re-queue identity checks that hit a temporary provider error (backoff elapsed) or got stuck.';

    public function handle(IdentityVerificationService $service): int
    {
        $count = $service->retryDue();
        $this->info("Queued {$count} identity check(s).");

        return self::SUCCESS;
    }
}
