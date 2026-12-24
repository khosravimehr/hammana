<?php

namespace App\Modules\Accounts\Services;

use App\Models\User;
use App\Modules\Accounts\Enums\UserStatus;
use App\Modules\Accounts\Events\AccountDeactivated;
use App\Modules\Notifications\Services\SmsService;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

/**
 * Self-service deactivation and deletion (ARCHITECTURE §8.14, §8.60):
 * - deactivate: the account is hidden and signed out; signing in again restores it;
 * - request deletion: the same, plus anonymisation after the grace period, unless
 *   the member signs in before it ends.
 * Staff accounts are managed by a super admin and cannot use this.
 */
class AccountLifecycleService
{
    public function __construct(
        private readonly PasswordService $passwords,
        private readonly SmsService $sms,
        private readonly AuditLogger $audit,
        private readonly AccountAnonymiser $anonymiser,
    ) {}

    /** @throws InvalidArgumentException password | not_allowed */
    public function deactivate(User $user, #[\SensitiveParameter] string $password, ?string $reason = null): void
    {
        $this->check($user, $password);

        DB::transaction(function () use ($user, $reason) {
            $user->forceFill(['status' => UserStatus::Deactivated, 'deactivated_by' => 'self', 'deactivated_at' => now()])->save();
            $this->audit->log('account.deactivated', $user, ['by' => 'self', 'reason' => $reason ? mb_substr($reason, 0, 300) : null], $user);
        });

        $this->afterDeactivation($user);
    }

    /** @throws InvalidArgumentException password | not_allowed */
    public function requestDeletion(User $user, #[\SensitiveParameter] string $password, ?string $reason = null): void
    {
        $this->check($user, $password);
        $days = (int) setting('account.deletion_grace_days');

        DB::transaction(function () use ($user, $days, $reason) {
            $user->forceFill([
                'status' => UserStatus::Deactivated, 'deactivated_by' => 'self', 'deactivated_at' => now(),
                'deletion_requested_at' => now(), 'deletion_due_at' => now()->addDays($days),
            ])->save();
            $this->audit->log('account.deletion_requested', $user, ['grace_days' => $days, 'reason' => $reason ? mb_substr($reason, 0, 300) : null], $user);
        });

        $this->sms->sendTemplate($user->mobile, 'deletion_requested', ['days' => fa_num($days)], $user->id);
        $this->afterDeactivation($user);
    }

    /**
     * Called on a successful sign-in of a self-deactivated account: restores it and
     * cancels a pending deletion. Returns false when the account cannot be restored.
     */
    public function restoreOnLogin(User $user): bool
    {
        if ($user->status !== UserStatus::Deactivated || $user->deactivated_by !== 'self' || $user->anonymised_at !== null) {
            return false;
        }

        $hadDeletion = $user->deletion_requested_at !== null;
        $user->forceFill([
            'status' => UserStatus::Active, 'deactivated_by' => null, 'deactivated_at' => null,
            'deletion_requested_at' => null, 'deletion_due_at' => null,
        ])->save();
        $this->audit->log($hadDeletion ? 'account.deletion_cancelled' : 'account.restored', $user, [], $user);

        if ($hadDeletion) {
            $this->sms->sendTemplate($user->mobile, 'deletion_cancelled', [], $user->id);
        }

        return true;
    }

    /** Anonymises every account whose grace period has ended (scheduled daily). */
    public function purgeDue(): int
    {
        $count = 0;
        User::where('status', UserStatus::Deactivated->value)
            ->whereNotNull('deletion_due_at')->where('deletion_due_at', '<=', now())
            ->whereNull('anonymised_at')
            ->orderBy('id')
            ->each(function (User $user) use (&$count) {
                $this->anonymiser->anonymise($user);
                $count++;
            });

        return $count;
    }

    private function check(User $user, string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            throw new InvalidArgumentException('password');
        }
        // Suspended accounts stay as they are (no deletion to escape moderation); staff are managed by a super admin.
        if ($user->status !== UserStatus::Active || $user->isStaff() || $user->hasAnyRole(['counselor', 'center_manager'])) {
            throw new InvalidArgumentException('not_allowed');
        }
    }

    private function afterDeactivation(User $user): void
    {
        $this->passwords->terminateSessions($user);
        AccountDeactivated::dispatch($user);
    }
}
