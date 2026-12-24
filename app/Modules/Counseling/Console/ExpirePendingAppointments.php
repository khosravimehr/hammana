<?php

namespace App\Modules\Counseling\Console;

use App\Modules\Counseling\Services\AppointmentService;
use Illuminate\Console\Command;

class ExpirePendingAppointments extends Command
{
    protected $signature = 'counseling:expire-pending';

    protected $description = 'Closes appointment requests the center did not answer before their start time';

    public function handle(AppointmentService $appointments): int
    {
        $this->info('Closed '.$appointments->expirePending().' unanswered appointment request(s).');

        return self::SUCCESS;
    }
}
