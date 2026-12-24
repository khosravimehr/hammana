<?php

namespace App\Modules\Accounts\Services;

use App\Modules\Accounts\Enums\OtpPurpose;
use App\Modules\Accounts\Exceptions\OtpThrottled;
use App\Modules\Accounts\Models\OtpCode;
use App\Modules\Notifications\Services\SmsService;
use App\Support\Iran\Digits;
use App\Support\KeyedHash;
use Illuminate\Support\Facades\DB;

/**
 * One-time codes sent by SMS. Codes are stored only as an HMAC, expire quickly,
 * allow a limited number of wrong guesses and are rate-limited per mobile and per IP.
 */
class OtpService
{
    public const LENGTH = 6;

    public function __construct(private readonly SmsService $sms) {}

    /**
     * Creates a new code (invalidating earlier ones) and, when $deliver is true, sends it.
     * $deliver = false keeps the flow and rate limits identical for numbers that must not
     * receive an SMS (e.g. password reset for an unknown number).
     *
     * @throws OtpThrottled
     */
    public function issue(string $mobile, OtpPurpose $purpose, ?string $ip, bool $deliver = true, ?int $userId = null, string $context = '', array $details = []): int
    {
        $this->guardRateLimits($mobile, $purpose, $ip);

        $code = str_pad((string) random_int(0, 10 ** self::LENGTH - 1), self::LENGTH, '0', STR_PAD_LEFT);

        $otp = DB::transaction(function () use ($mobile, $purpose, $ip, $code, $context) {
            OtpCode::query()
                ->where('mobile', $mobile)->where('purpose', $purpose)
                ->whereNull('consumed_at')->where('expires_at', '>', now())
                ->update(['expires_at' => now()]);

            return OtpCode::create([
                'mobile' => $mobile,
                'purpose' => $purpose,
                'code_hash' => $this->hash($mobile, $purpose, $code, $context),
                'expires_at' => now()->addSeconds((int) setting('otp.ttl_seconds')),
                'ip' => $ip,
                'created_at' => now(),
            ]);
        });

        if ($deliver) {
            $this->sms->sendTemplate($mobile, 'otp_'.$purpose->value, ['code' => $code] + $details, $userId);
        }

        return $otp->id;
    }

    public function cancel(string $mobile, OtpPurpose $purpose, int $id): void
    {
        OtpCode::whereKey($id)->where('mobile', $mobile)->where('purpose', $purpose)
            ->whereNull('consumed_at')->update(['consumed_at' => now()]);
    }

    /** Checks and consumes a code. Wrong guesses count towards the per-code attempt limit. */
    public function verify(string $mobile, OtpPurpose $purpose, #[\SensitiveParameter] string $code, string $context = ''): bool
    {
        $code = preg_replace('/\D/', '', Digits::toLatin($code)) ?? '';

        if (strlen($code) !== self::LENGTH) {
            return false;
        }

        return DB::transaction(function () use ($mobile, $purpose, $code, $context) {
            /** @var OtpCode|null $otp */
            $otp = OtpCode::query()
                ->where('mobile', $mobile)->where('purpose', $purpose)
                ->whereNull('consumed_at')->where('expires_at', '>', now())
                ->latest('id')->lockForUpdate()->first();

            if ($otp === null || $otp->attempts >= (int) setting('otp.max_attempts')) {
                return false;
            }

            if (! hash_equals($otp->code_hash, $this->hash($mobile, $purpose, $code, $context))) {
                $otp->increment('attempts');

                return false;
            }

            $otp->forceFill(['consumed_at' => now()])->save();

            return true;
        });
    }

    /** Seconds until another code may be requested for this number and purpose (0 = now). */
    public function secondsUntilResend(string $mobile, OtpPurpose $purpose): int
    {
        $last = OtpCode::query()->where('mobile', $mobile)->where('purpose', $purpose)->latest('id')->value('created_at');

        if ($last === null) {
            return 0;
        }

        $availableAt = $last->copy()->addSeconds((int) setting('otp.resend_cooldown_seconds'));

        return max(0, (int) ceil(now()->diffInSeconds($availableAt, false)));
    }

    /** @throws OtpThrottled */
    private function guardRateLimits(string $mobile, OtpPurpose $purpose, ?string $ip): void
    {
        $wait = $this->secondsUntilResend($mobile, $purpose);
        if ($wait > 0) {
            throw new OtpThrottled($wait);
        }

        $hourAgo = now()->subHour();

        $perMobile = OtpCode::query()->where('mobile', $mobile)->where('created_at', '>', $hourAgo);
        if ($perMobile->count() >= (int) setting('otp.max_per_mobile_per_hour')) {
            throw new OtpThrottled($this->secondsUntilWindowFrees($perMobile));
        }

        if ($ip !== null) {
            $perIp = OtpCode::query()->where('ip', $ip)->where('created_at', '>', $hourAgo);
            if ($perIp->count() >= (int) setting('otp.max_per_ip_per_hour')) {
                throw new OtpThrottled($this->secondsUntilWindowFrees($perIp));
            }
        }
    }

    private function secondsUntilWindowFrees($query): int
    {
        $oldest = (clone $query)->orderBy('created_at')->value('created_at');

        return $oldest ? max(1, (int) ceil(now()->diffInSeconds($oldest->copy()->addHour(), false))) : 3600;
    }

    private function hash(string $mobile, OtpPurpose $purpose, string $code, string $context): string
    {
        return KeyedHash::make('otp:'.$purpose->value, $mobile.'|'.$code.($context === '' ? '' : '|'.$context));
    }
}
