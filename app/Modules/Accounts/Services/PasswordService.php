<?php

namespace App\Modules\Accounts\Services;

use App\Models\User;
use App\Modules\Accounts\Enums\OtpPurpose;
use App\Modules\Notifications\Services\SmsService;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PasswordService
{
    public function __construct(
        private readonly OtpService $otp,
        private readonly LoginService $login,
        private readonly SmsService $sms,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Step 1 of the reset. The response is identical whether or not the number has an
     * account; a code is only delivered to registered numbers.
     */
    public function requestReset(string $mobile, ?string $ip): void
    {
        $user = User::where('mobile', $mobile)->first();

        $this->otp->issue($mobile, OtpPurpose::PasswordReset, $ip, deliver: $user !== null, userId: $user?->id);
    }

    /** Step 2: verify the code and set the new password. Returns false on any failure. */
    public function reset(string $mobile, string $code, string $newPassword): bool
    {
        if (! $this->otp->verify($mobile, OtpPurpose::PasswordReset, $code)) {
            return false;
        }

        $user = User::where('mobile', $mobile)->first();

        if ($user === null) {
            return false;
        }

        $this->apply($user, $newPassword, 'auth.password_reset');

        return true;
    }

    /** Change from the account page; the current password is required. */
    public function change(User $user, string $currentPassword, string $newPassword, ?string $keepSessionId): bool
    {
        if (! Hash::check($currentPassword, $user->password)) {
            return false;
        }

        $this->apply($user, $newPassword, 'auth.password_changed', $keepSessionId);

        return true;
    }

    /** Signs the user out everywhere except the given session (null = everywhere). */
    public function terminateSessions(User $user, ?string $exceptSessionId = null): int
    {
        return DB::table('sessions')
            ->where('user_id', $user->id)
            ->when($exceptSessionId, fn ($q) => $q->where('id', '!=', $exceptSessionId))
            ->delete();
    }

    private function apply(User $user, string $newPassword, string $auditAction, ?string $keepSessionId = null): void
    {
        $user->forceFill([
            'password' => $newPassword,
            'password_changed_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();

        $this->terminateSessions($user, $keepSessionId);
        $this->audit->log($auditAction, $user, [], $user);
        $this->sms->sendTemplate($user->mobile, 'password_changed', [], $user->id);
    }
}
