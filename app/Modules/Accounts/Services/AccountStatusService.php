<?php

namespace App\Modules\Accounts\Services;

use App\Models\User;
use App\Modules\Accounts\Enums\UserStatus;
use App\Modules\Accounts\Events\AccountSuspended;
use App\Modules\Notifications\Services\SmsService;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AccountStatusService
{
    public function __construct(
        private readonly PasswordService $passwords,
        private readonly SmsService $sms,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws AuthorizationException when the actor may not suspend this account
     */
    public function suspend(User $user, string $reason, User $actor): void
    {
        $this->guard($user, $actor);

        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new InvalidArgumentException('A suspension reason is required.');
        }

        if ($user->status === UserStatus::Suspended) {
            return;
        }
        if ($user->status === UserStatus::Deleted) {
            throw new InvalidArgumentException('An anonymised account cannot be suspended.');
        }

        DB::transaction(function () use ($user, $reason, $actor) {
            $user->forceFill([
                'status' => UserStatus::Suspended,
                'suspended_at' => now(),
                'suspension_reason' => mb_substr($reason, 0, 500),
            ])->save();

            $this->audit->log('account.suspended', $user, ['reason' => $reason], $actor);
        });

        // Active sessions end immediately; EnsureAccountIsActive also catches remember-me logins.
        $this->passwords->terminateSessions($user);
        $this->sms->sendTemplate($user->mobile, 'account_suspended', [], $user->id);

        // Other modules end what the suspended member had in progress (e.g. introductions).
        AccountSuspended::dispatch($user, $actor);
    }

    /** @throws AuthorizationException */
    public function reactivate(User $user, User $actor, ?string $note = null): void
    {
        $this->guard($user, $actor);

        if ($user->status === UserStatus::Active) {
            return;
        }
        if ($user->status === UserStatus::Deleted) {
            throw new InvalidArgumentException('An anonymised account cannot be reactivated.');
        }

        DB::transaction(function () use ($user, $actor, $note) {
            $previous = $user->status->value;
            $user->forceFill(['status' => UserStatus::Active, 'suspended_at' => null, 'suspension_reason' => null,
                'deactivated_by' => null, 'deactivated_at' => null, 'deletion_requested_at' => null, 'deletion_due_at' => null,
            ])->save();

            $this->audit->log('account.reactivated', $user, ['previous_status' => $previous, 'note' => $note], $actor);
        });

        $this->sms->sendTemplate($user->mobile, 'account_reactivated', [], $user->id);
    }

    /** @throws AuthorizationException */
    private function guard(User $user, User $actor): void
    {
        if (! $actor->can('members.suspend')) {
            throw new AuthorizationException;
        }

        if ($user->is($actor)) {
            throw new AuthorizationException('You cannot change the status of your own account.');
        }

        // Only a super admin can change the status of other staff accounts.
        if ($user->isStaff() && ! $actor->hasRole('super_admin')) {
            throw new AuthorizationException;
        }
    }
}
