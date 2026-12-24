<?php

namespace App\Modules\Operations\Console;

use App\Modules\Operations\Services\DoctorService;
use Illuminate\Console\Command;

class DoctorCommand extends Command
{
    protected $signature = 'zaryab:doctor';

    protected $description = 'Production readiness review: environment, providers, database, PHP, seed data and runtime health';

    public function handle(DoctorService $doctor): int
    {
        $report = $doctor->report();

        foreach ($report as $section => $rows) {
            $this->newLine();
            $this->line("<options=bold>{$section}</>");
            foreach ($rows as $row) {
                $badge = match ($row['status']) {
                    'ok' => '<fg=green>  OK  </>',
                    'warn' => '<fg=yellow> WARN </>',
                    default => '<fg=red> FAIL </>',
                };
                $this->line("{$badge} ".str_pad($row['check'], 30).' '.$row['detail']);
            }
        }

        $failures = $doctor->failures($report);
        $warnings = collect($report)->flatten(1)->where('status', 'warn')->count();
        $this->newLine();

        if ($failures > 0) {
            $this->error("{$failures} check(s) failed, {$warnings} warning(s). Fix the failures before going live.");

            return self::FAILURE;
        }
        $this->info("Ready: no failures, {$warnings} warning(s).");

        return self::SUCCESS;
    }
}
