<?php

namespace App\Modules\Membership\Console;

use App\Models\User;
use App\Modules\Membership\Models\Membership;
use App\Modules\Notifications\Notifications\MemberNotice;
use App\Modules\Notifications\Services\SmsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Reminds members whose membership ends within `membership.expiry_reminder_days` (once per end date). */
class RemindExpiringCommand extends Command
{
    protected $signature = 'memberships:remind';

    protected $description = 'Remind members whose membership is about to end.';

    public function handle(SmsService $sms): int
    {
        $days = (int) setting('membership.expiry_reminder_days');
        $count = 0;

        // Latest end per member (stacked periods count as one membership).
        $ends = Membership::whereNull('revoked_at')->where('ends_at', '>', now())
            ->toBase()->select('user_id', DB::raw('MAX(ends_at) as ends_at'))->groupBy('user_id')
            ->havingRaw('MAX(ends_at) <= ?', [now()->addDays($days)])->get();

        foreach ($ends as $row) {
            $key = "membership-remind:{$row->user_id}:".substr((string) $row->ends_at, 0, 10);
            $user = User::find($row->user_id);
            if ($user === null || ! $user->isActive() || ! Cache::add($key, 1, now()->addDays(40))) {
                continue;
            }

            $left = max(1, (int) ceil(now()->diffInDays($row->ends_at, true)));
            $user->notify(new MemberNotice('membership_expiring', 'عضویت شما '.fa_num($left).' روز دیگر به پایان می‌رسد. برای ادامه ارسال و پذیرش درخواست، بسته را تمدید کنید.', route('membership')));
            $sms->sendTemplate($user->mobile, 'membership_expiring', ['days' => fa_num($left)], $user->id);
            $count++;
        }

        $this->info("Reminded {$count} member(s).");

        return self::SUCCESS;
    }
}
