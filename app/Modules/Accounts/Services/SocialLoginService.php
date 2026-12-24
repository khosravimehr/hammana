<?php

namespace App\Modules\Accounts\Services;

use App\Models\User;
use App\Modules\Accounts\Enums\LoginOutcome;
use App\Modules\Accounts\Enums\UserStatus;
use App\Modules\Accounts\Models\SocialAccount;
use App\Support\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use InvalidArgumentException;

/**
 * Optional external sign-in (ARCHITECTURE §8.16): a provider identity can only sign in
 * to an account it was linked to from that account's security page. It never creates
 * an account, because every account must prove its mobile number with an OTP.
 */
class SocialLoginService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @throws InvalidArgumentException already_linked_elsewhere | provider_already_linked */
    public function link(User $user, string $provider, string $providerUserId, ?string $email): SocialAccount
    {
        $existing = SocialAccount::where(['provider' => $provider, 'provider_user_id' => $providerUserId])->first();
        if ($existing !== null) {
            if ($existing->user_id === $user->id) {
                return $existing;
            }
            throw new InvalidArgumentException('already_linked_elsewhere');
        }

        if ($user->socialAccounts()->where('provider', $provider)->exists()) {
            throw new InvalidArgumentException('provider_already_linked');
        }

        try {
            $account = $user->socialAccounts()->create([
                'provider' => $provider,
                'provider_user_id' => $providerUserId,
                'email' => $email,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new InvalidArgumentException('already_linked_elsewhere');
        }

        $this->audit->log('auth.social_linked', $user, ['provider' => $provider], $user);

        return $account;
    }

    public function unlink(User $user, string $provider): void
    {
        if ($user->socialAccounts()->where('provider', $provider)->delete() > 0) {
            $this->audit->log('auth.social_unlinked', $user, ['provider' => $provider], $user);
        }
    }

    /** Signs in the linked account; NotLinked is reported as InvalidCredentials. */
    public function login(string $provider, string $providerUserId): LoginOutcome
    {
        $account = SocialAccount::with('user')->where(['provider' => $provider, 'provider_user_id' => $providerUserId])->first();
        $user = $account?->user;

        if ($user === null) {
            return LoginOutcome::InvalidCredentials;
        }
        if ($user->status === UserStatus::Suspended) {
            return LoginOutcome::Suspended;
        }
        $restored = false;
        if ($user->status === UserStatus::Deactivated) {
            if (! app(AccountLifecycleService::class)->restoreOnLogin($user)) {
                return LoginOutcome::Deactivated;
            }
            $restored = true;
        }
        if ($user->status === UserStatus::Deleted) {
            return LoginOutcome::InvalidCredentials;
        }

        Auth::login($user);
        Session::regenerate();
        if ($restored) {
            Session::flash('status', 'خوش برگشتید؛ حساب شما دوباره فعال شد.');
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $account->forceFill(['last_used_at' => now()])->save();
        $this->audit->log('auth.login', $user, ['method' => $provider], $user);

        return LoginOutcome::Success;
    }
}
