<?php

namespace App\Modules\Membership\Console;

use App\Modules\Membership\Services\CreditLedger;
use Illuminate\Console\Command;

class ExpireCreditsCommand extends Command
{
    protected $signature = 'credits:expire';

    protected $description = 'Write off introduction credits whose lot has expired (ledger "expire" rows).';

    public function handle(CreditLedger $ledger): int
    {
        $this->info('Expired '.$ledger->expireDue().' credit lot(s).');

        return self::SUCCESS;
    }
}
