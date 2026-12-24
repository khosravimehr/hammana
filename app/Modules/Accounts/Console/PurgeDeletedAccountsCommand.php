<?php

namespace App\Modules\Accounts\Console;

use App\Modules\Accounts\Services\AccountLifecycleService;
use Illuminate\Console\Command;

class PurgeDeletedAccountsCommand extends Command
{
    protected $signature = 'accounts:purge-deleted';

    protected $description = 'Anonymise accounts whose deletion grace period has ended';

    public function handle(AccountLifecycleService $lifecycle): int
    {
        $count = $lifecycle->purgeDue();
        $this->info("Anonymised {$count} account(s).");

        return self::SUCCESS;
    }
}
