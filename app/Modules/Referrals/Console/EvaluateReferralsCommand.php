<?php

namespace App\Modules\Referrals\Console;

use App\Modules\Referrals\Services\ReferralService;
use Illuminate\Console\Command;

class EvaluateReferralsCommand extends Command
{
    protected $signature = 'referrals:evaluate';

    protected $description = 'Qualify registered referrals whose invitee became a genuine member, and grant rewards.';

    public function handle(ReferralService $referrals): int
    {
        $this->info('Qualified '.$referrals->evaluatePending().' referral(s).');

        return self::SUCCESS;
    }
}
