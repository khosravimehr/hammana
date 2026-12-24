<?php

namespace App\Modules\Accounts\Services;

use App\Models\User;
use App\Modules\Accounts\Enums\LoginOutcome;
use App\Modules\Accounts\Enums\UserStatus;
use App\Support\Audit\AuditLogger;
use App\Support\Iran\Mobile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;

class LoginService
{
    /** Attempts allowed per IP across all accounts within the lockout window. */
    private const IP_MAX_ATTEMPTS = 30;

    public function __construct(private readonly AuditLogger $audit) {}

    /** Finds a user by mobile number (any common Iranian format). */
    public function findByLogin(string $login): ?User
    {
        $mobile = Mobile::normalize($login);

        return $mobile === null ? null : User::where('mobile', $mobile)->first();
    }

    public function attempt(string $login, string $password, bool $remember, ?string $ip): LoginOutcome
    {
        $accountKey = 'login:'.sha1(Mobile::normalize($login) ?? 'invalid').'|'.$ip;
        $ipKey = 'login-ip:'.$ip;
        $decay = (int) setting('auth.login_lockout_seconds');

        if (RateLimiter::tooManyAttempts($accountKey, (int) setting('auth.login_max_attempts'))
            || RateLimiter::tooManyAttempts($ipKey, self::IP_MAX_ATTEMPTS)) {
            return LoginOutcome::Throttled;
        }

        $user = $this->findByLogin($login);

        // Hash even when the user does not exist so response time does not reveal it.
        static $dummyHash;
        $dummyHash ??= Hash::make('zaryab-timing-equaliser');
        $valid = Hash::check($password, $user?->password ?? $dummyHash);

        if ($user === null || ! $valid) {
            RateLimiter::hit($accountKey, $decay);
            RateLimiter::hit($ipKey, $decay);

            if ($user !== null) {
                $this->audit->log('auth.login_failed', $user, [], $user);
            }

            return LoginOutcome::InvalidCredentials;
        }

        RateLimiter::clear($accountKey);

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

        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $password])->save();
        }

        Auth::login($user, $remember);
        Session::regenerate();
        if ($restored) {
            Session::flash('status', 'خوش برگشتید؛ حساب شما دوباره فعال شد.');
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->log('auth.login', $user, ['remember' => $remember], $user);

        return LoginOutcome::Success;
    }

    public function secondsUntilUnlocked(string $login, ?string $ip): int
    {
        $accountKey = 'login:'.sha1(Mobile::normalize($login) ?? 'invalid').'|'.$ip;

        return max(RateLimiter::availableIn($accountKey), RateLimiter::availableIn('login-ip:'.$ip));
    }
}
