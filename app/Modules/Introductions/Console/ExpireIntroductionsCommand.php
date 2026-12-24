<?php

namespace App\Modules\Introductions\Console;

use App\Modules\Introductions\Services\IntroductionService;
use Illuminate\Console\Command;

class ExpireIntroductionsCommand extends Command
{
    protected $signature = 'introductions:expire';

    protected $description = 'Expire unanswered introduction requests and refund their senders.';

    public function handle(IntroductionService $introductions): int
    {
        $this->info('Expired '.$introductions->expireDue().' request(s).');

        return self::SUCCESS;
    }
}
