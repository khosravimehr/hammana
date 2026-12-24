<?php

namespace App\Modules\Operations\Console;

use App\Modules\Operations\Services\PruneService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PruneCommand extends Command
{
    protected $signature = 'zaryab:prune';

    protected $description = 'Delete expired OTP codes, old SMS logs, read notifications, stale compatibility rows, old failed jobs and expired cache rows (scheduled daily)';

    public function handle(PruneService $prune): int
    {
        $counts = $prune->run();
        $this->table(['Data', 'Rows deleted'], collect($counts)->map(fn ($n, $k) => [$k, $n])->values()->all());
        Log::info('Retention prune finished', $counts);

        return self::SUCCESS;
    }
}
