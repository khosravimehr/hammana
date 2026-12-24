<?php

namespace App\Modules\Referrals\Services;

use App\Models\User;
use App\Modules\Accounts\Enums\UserStatus;
use App\Modules\Identity\Services\IdentityVerificationService;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Membership\Enums\LotKind;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Notifications\Notifications\MemberNotice;
use App\Modules\Notifications\Services\SmsService;
use App\Modules\Referrals\Models\Referral;
use App\Modules\Referrals\Models\ReferralReward;
use App\Support\Audit\AuditLogger;
use App\Support\Iran\Mobile;
use App\Support\KeyedHash;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Referral program (spec §13, ARCHITECTURE §8.7).
 *   invited → registered (the invited mobile registers) → qualified (mobile verified, profile
 *   complete, identity A and B verified, account active) | rejected (staff).
 * Every `referrals.threshold` qualified referrals add `referrals.reward_days` membership days;
 * leftovers carry over. Rewards are days and introduction credits, and each referral counts once.
 */
class ReferralService
{
    public function __construct(
        private readonly SmsService $sms,
        private readonly IdentityVerificationService $identity,
        private readonly CreditLedger $credits,
        private readonly MembershipService $memberships,
        private readonly AuditLogger $audit,
    ) {}

    public function canInvite(User $referrer): bool
    {
        return $this->identity->isFullyVerified($referrer);
    }

    /**
     * @throws InvalidArgumentException identity_required | invalid | self | unavailable | daily_limit
     */
    /**
     * @param  bool  $includeName  the member chose to show their first name in the SMS; otherwise the
     *                             anonymous text is used (the SMS reveals that the sender uses hammana).
     */
    public function invite(User $referrer, string $input, bool $includeName = false): Referral
    {
        if (! $this->canInvite($referrer)) {
            throw new InvalidArgumentException('identity_required');
        }

        $mobile = Mobile::normalize($input) ?? throw new InvalidArgumentException('invalid');

        if ($mobile === $referrer->mobile) {
            throw new InvalidArgumentException('self');
        }

        $hash = KeyedHash::make('referral-mobile', $mobile);

        // Existing members and numbers already invited cannot be (re-)invited. One generic
        // answer for both, so the form does not reveal who is a member.
        if (User::where('mobile', $mobile)->exists() || Referral::where('active_key', $hash)->exists()) {
            throw new InvalidArgumentException('unavailable');
        }

        if (Referral::where('referrer_id', $referrer->id)->where('created_at', '>', now()->subDay())->count() >= (int) setting('referrals.max_invites_per_day')) {
            throw new InvalidArgumentException('daily_limit');
        }

        try {
            $referral = Referral::create([
                'referrer_id' => $referrer->id,
                'invitee_mobile_hash' => $hash,
                'invitee_mobile_masked' => Mobile::mask($mobile),
            ]);
            $referral->forceFill(['active_key' => $hash])->save();
        } catch (UniqueConstraintViolationException) {
            throw new InvalidArgumentException('unavailable');
        }

        $this->sms->sendTemplate($mobile, 'referral_invite', ['message' => $this->inviteMessage($referrer, $includeName)], $referrer->id);
        $this->audit->log('referral.invited', $referrer, ['referral_id' => $referral->id, 'with_name' => $includeName], $referrer);

        return $referral;
    }

    /** The invitation SMS text, also shown to the member as a preview before sending. */
    public function inviteMessage(User $referrer, bool $includeName): string
    {
        $template = branded_text((string) setting($includeName ? 'referrals.invite_message' : 'referrals.invite_message_anonymous'));

        // Without consent the name never appears, even if an admin put :name in the anonymous text.
        return str_replace([':name', ':link'], [$includeName ? $referrer->first_name : 'یکی از دوستانتان', route('register')], $template);
    }

    public function hasInvitation(string $verifiedMobile): bool
    {
        return Referral::where('active_key', KeyedHash::make('referral-mobile', $verifiedMobile))
            ->where('status', 'invited')->exists();
    }

    public function awaitingQualification(User $member): bool
    {
        return Referral::where(['invitee_user_id' => $member->id, 'status' => 'registered'])->exists();
    }

    /** A new account whose mobile was invited is attributed to that invitation. */
    public function attribute(User $invitee): void
    {
        $referral = Referral::where('active_key', KeyedHash::make('referral-mobile', $invitee->mobile))->where('status', 'invited')->first();

        if ($referral === null || $referral->referrer_id === $invitee->id) {
            return;
        }

        $referral->forceFill(['invitee_user_id' => $invitee->id, 'status' => 'registered', 'registered_at' => now()])->save();
        $this->evaluate($invitee);
    }

    /** Qualifies the invitee's referral once they are a genuine member, then rewards. */
    public function evaluate(User $invitee): void
    {
        $referral = Referral::where(['invitee_user_id' => $invitee->id, 'status' => 'registered'])->first();
        if ($referral === null || ! $this->isGenuine($invitee)) {
            return;
        }

        $updated = Referral::whereKey($referral->id)->where('status', 'registered')
            ->update(['status' => 'qualified', 'qualified_at' => now(), 'updated_at' => now()]);

        if ($updated === 1) {
            $this->reward($referral->referrer_id);
        }
    }

    /** Scheduler safety net: evaluates every registered (not yet qualified) referral. */
    public function evaluatePending(): int
    {
        $count = 0;
        Referral::with('invitee')->where('status', 'registered')->whereNotNull('invitee_user_id')->limit(500)->get()
            ->each(function (Referral $r) use (&$count) {
                $this->evaluate($r->invitee);
                $count += $r->fresh()->status === 'qualified' ? 1 : 0;
            });

        // Recover interrupted grants and apply a reduced threshold to unspent referrals.
        Referral::query()->select('referrer_id')->where('status', 'qualified')->whereNull('referral_reward_id')
            ->groupBy('referrer_id')->havingRaw('COUNT(*) >= ?', [max(1, (int) setting('referrals.threshold'))])
            ->chunkById(100, function ($groups) {
                foreach ($groups as $group) {
                    $this->reward($group->referrer_id);
                }
            }, 'referrer_id');

        return $count;
    }

    /** Grants as many rewards as complete groups of qualified, unrewarded referrals allow. */
    public function reward(int $referrerId): int
    {
        $threshold = max(1, (int) setting('referrals.threshold'));
        $days = (int) setting('referrals.reward_days');
        $credits = $threshold * (int) setting('referrals.credits_per_friend');

        $granted = DB::transaction(function () use ($referrerId, $threshold, $days, $credits) {
            $granted = 0;
            $open = Referral::where(['referrer_id' => $referrerId, 'status' => 'qualified'])->whereNull('referral_reward_id')
                ->orderBy('qualified_at')->orderBy('id')->lockForUpdate()->get();

            foreach ($open->chunk($threshold) as $group) {
                if ($group->count() < $threshold) {
                    break; // progress carries over to the next reward
                }

                $reward = ReferralReward::create(['user_id' => $referrerId, 'referrals_count' => $threshold, 'days' => $days]);
                Referral::whereKey($group->pluck('id'))->update(['referral_reward_id' => $reward->id]);
                $period = $this->memberships->extend($referrerId, $days, 'referral_reward', 'referral_reward', $reward->id, 'پاداش معرفی دوستان');
                if ($credits > 0) {
                    $this->credits->grant(
                        $referrerId, LotKind::Referral, $credits, $period->ends_at, 'referral_reward:'.$reward->id,
                        note: 'پاداش معرفی دوستان', sourceType: 'referral_reward', sourceId: $reward->id,
                    );
                }
                $granted++;
            }

            return $granted;
        }, 3);

        if ($granted > 0) {
            $referrer = User::find($referrerId);
            $this->audit->log('referral.rewarded', $referrer, ['rewards' => $granted, 'days' => $days * $granted, 'credits' => $credits * $granted]);
            $bonus = $credits ? ' و '.fa_num($credits * $granted).' اعتبار معرفی' : '';
            $referrer?->notify(new MemberNotice('referral_reward', 'تبریک! به پاس معرفی دوستانتان '.fa_num($days * $granted).' روز عضویت'.$bonus.' هدیه گرفتید.', route('credits')));
        }

        return $granted;
    }

    /** @return array{qualified: int, toward_next: int, threshold: int, rewards: int} */
    public function progress(User $referrer): array
    {
        $threshold = max(1, (int) setting('referrals.threshold'));
        $qualified = Referral::where(['referrer_id' => $referrer->id, 'status' => 'qualified'])->count();
        $unrewarded = Referral::where(['referrer_id' => $referrer->id, 'status' => 'qualified'])->whereNull('referral_reward_id')->count();

        return [
            'qualified' => $qualified,
            'toward_next' => $unrewarded % $threshold,
            'threshold' => $threshold,
            'rewards' => ReferralReward::where('user_id', $referrer->id)->count(),
        ];
    }

    /** Staff marks a referral invalid (referrals.manage). A granted reward is not reversed. */
    public function reject(Referral $referral, User $actor, string $reason): void
    {
        if (! $actor->can('referrals.manage')) {
            throw new AuthorizationException;
        }
        if ($referral->referral_reward_id !== null) {
            throw new InvalidArgumentException('already_rewarded');
        }

        $referral->forceFill(['status' => 'rejected', 'active_key' => null, 'rejection_reason' => mb_substr(trim($reason), 0, 60)])->save();
        $this->audit->log('referral.rejected', $referral->referrer, ['referral_id' => $referral->id, 'reason' => $reason], $actor);
    }

    /**
     * Signals for staff review (not automatic penalties).
     *
     * @return list<string>
     */
    public function flags(Referral $referral): array
    {
        $flags = [];
        if ($referral->invitee_user_id) {
            $ips = fn (int $id) => DB::table('user_consents')->where('user_id', $id)->whereNotNull('ip')->pluck('ip')->unique();
            if ($ips($referral->invitee_user_id)->intersect($ips($referral->referrer_id))->isNotEmpty()) {
                $flags[] = 'same_ip';
            }
            if ($referral->invitee?->status === UserStatus::Suspended) {
                $flags[] = 'invitee_suspended';
            }
        }
        if (Referral::where('referrer_id', $referral->referrer_id)->where('created_at', '>', now()->subWeek())->count() > 20) {
            $flags[] = 'burst';
        }

        return $flags;
    }

    private function isGenuine(User $invitee): bool
    {
        return $invitee->status === UserStatus::Active
            && $invitee->isMember()
            && $invitee->mobile_verified_at !== null
            && MemberProfile::where('user_id', $invitee->id)->whereNotNull('completed_at')->exists()
            && $this->identity->isFullyVerified($invitee);
    }
}
