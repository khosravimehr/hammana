<?php

namespace App\Modules\Accounts\Services;

use App\Models\User;
use App\Modules\Accounts\Enums\OtpPurpose;
use App\Modules\Accounts\Exceptions\MobileAlreadyRegistered;
use App\Support\Audit\AuditLogger;
use App\Support\Iran\PersianText;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

/**
 * Registration: mobile → OTP → account details. The account row is created only after
 * the mobile number is proven, so every account is verified and active from the start.
 */
class RegistrationService
{
    private const SESSION_KEY = 'registration.verified_mobile';

    public function __construct(
        private readonly OtpService $otp,
        private readonly LegalService $legal,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Sends a registration code. Codes are sent even for numbers that already have an
     * account: whether the number is registered is revealed only after the code proves
     * ownership, so the form cannot be used to probe which numbers are members.
     */
    public function start(string $mobile, ?string $ip): void
    {
        $this->otp->issue($mobile, OtpPurpose::Registration, $ip);
    }

    /** Verifies the code and remembers the proven mobile in the session. */
    public function verifyMobile(string $mobile, string $code): bool
    {
        if (! $this->otp->verify($mobile, OtpPurpose::Registration, $code)) {
            return false;
        }

        Session::put(self::SESSION_KEY, [
            'mobile' => $mobile,
            'expires_at' => now()->addMinutes((int) config('zaryab.registration.verified_mobile_ttl_minutes'))->timestamp,
        ]);

        return true;
    }

    /** The mobile number proven in this session, if still valid. */
    public function verifiedMobile(): ?string
    {
        $state = Session::get(self::SESSION_KEY);

        if (! is_array($state) || ($state['expires_at'] ?? 0) < now()->timestamp) {
            return null;
        }

        return $state['mobile'] ?? null;
    }

    public function isRegistered(string $mobile): bool
    {
        return User::where('mobile', $mobile)->exists();
    }

    /**
     * @param  array{first_name: string, last_name: string, password: string}  $data
     * @param  string  $role  member, or center_manager for a counseling-center applicant
     * @param  (\Closure(User): void)|null  $then  runs inside the same transaction (e.g. opens the center application)
     *
     * @throws MobileAlreadyRegistered
     */
    public function complete(string $mobile, array $data, ?string $ip, ?string $userAgent, string $role = 'member', ?\Closure $then = null): User
    {
        try {
            $user = DB::transaction(function () use ($mobile, $data, $ip, $userAgent, $role, $then) {
                if (User::where('mobile', $mobile)->lockForUpdate()->exists()) {
                    throw new MobileAlreadyRegistered;
                }

                $user = new User([
                    'mobile' => $mobile,
                    'first_name' => PersianText::normalize($data['first_name']),
                    'last_name' => PersianText::normalize($data['last_name']),
                    'password' => $data['password'],
                ]);
                $user->forceFill(['mobile_verified_at' => now(), 'password_changed_at' => now()])->save();
                $user->assignRole($role);

                $this->legal->recordAcceptance($user, $ip, $userAgent);
                $this->audit->log('account.registered', $user, ['role' => $role], $user);
                if ($then !== null) {
                    $then($user);
                }

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // A parallel request registered the same mobile between the check and the insert.
            throw new MobileAlreadyRegistered;
        }

        Session::forget(self::SESSION_KEY);
        event(new Registered($user));

        return $user;
    }
}
