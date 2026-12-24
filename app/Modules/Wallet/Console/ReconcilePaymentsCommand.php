<?php

namespace App\Modules\Wallet\Console;

use App\Modules\Wallet\Services\PaymentService;
use Illuminate\Console\Command;

class ReconcilePaymentsCommand extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Verify payments whose callback never arrived; expire unpaid ones after a day.';

    public function handle(PaymentService $payments): int
    {
        $this->info('Settled '.$payments->reconcile().' payment(s).');

        return self::SUCCESS;
    }
}
