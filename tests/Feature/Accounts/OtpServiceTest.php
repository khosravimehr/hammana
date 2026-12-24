<?php

namespace Tests\Feature\Accounts;

use App\Modules\Accounts\Enums\OtpPurpose;
use App\Modules\Accounts\Exceptions\OtpThrottled;
use App\Modules\Accounts\Models\OtpCode;
use App\Modules\Accounts\Services\OtpService;
use App\Modules\Notifications\Models\SmsMessage;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OtpServiceTest extends TestCase
{
    private const MOBILE = '09121234567';

    private function otp(): OtpService
    {
        return app(OtpService::class);
    }

    public function test_issues_a_code_that_verifies_once(): void
    {
        $this->otp()->issue(self::MOBILE, OtpPurpose::Registration, '10.0.0.1');
        $code = $this->lastCodeFor(self::MOBILE);

        $this->assertTrue($this->otp()->verify(self::MOBILE, OtpPurpose::Registration, $code));
        $this->assertFalse($this->otp()->verify(self::MOBILE, OtpPurpose::Registration, $code), 'A code must be single use.');
    }

    public function test_code_is_stored_only_as_a_hash_and_not_in_the_sms_log(): void
    {
        $this->otp()->issue(self::MOBILE, OtpPurpose::Registration, '10.0.0.1');
        $code = $this->lastCodeFor(self::MOBILE);

        $row = DB::table('otp_codes')->first();
        $this->assertNotSame($code, $row->code_hash);
        $this->assertStringNotContainsString($code, $row->code_hash);

        $sms = SmsMessage::first();
        $this->assertNull($sms->body, 'OTP text must not be persisted.');
        $this->assertSame('0912***4567', $sms->recipient_masked);
        $this->assertSame(SmsMessage::STATUS_SENT, $sms->status);
    }

    public function test_accepts_persian_digits(): void
    {
        $this->otp()->issue(self::MOBILE, OtpPurpose::Registration, null);
        $code = strtr($this->lastCodeFor(self::MOBILE), ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);

        $this->assertTrue($this->otp()->verify(self::MOBILE, OtpPurpose::Registration, $code));
    }

    public function test_purposes_are_isolated(): void
    {
        $this->otp()->issue(self::MOBILE, OtpPurpose::Registration, null);
        $code = $this->lastCodeFor(self::MOBILE);

        $this->assertFalse($this->otp()->verify(self::MOBILE, OtpPurpose::PasswordReset, $code));
    }

    public function test_code_expires(): void
    {
        $this->otp()->issue(self::MOBILE, OtpPurpose::Registration, null);
        $code = $this->lastCodeFor(self::MOBILE);

        $this->travel((int) setting('otp.ttl_seconds') + 1)->seconds();

        $this->assertFalse($this->otp()->verify(self::MOBILE, OtpPurpose::Registration, $code));
    }

    public function test_code_is_locked_after_too_many_wrong_attempts(): void
    {
        $this->otp()->issue(self::MOBILE, OtpPurpose::Registration, null);
        $code = $this->lastCodeFor(self::MOBILE);
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < (int) setting('otp.max_attempts'); $i++) {
            $this->assertFalse($this->otp()->verify(self::MOBILE, OtpPurpose::Registration, $wrong));
        }

        $this->assertFalse($this->otp()->verify(self::MOBILE, OtpPurpose::Registration, $code), 'Correct code must fail once locked.');
    }

    public function test_new_code_invalidates_the_previous_one(): void
    {
        $this->otp()->issue(self::MOBILE, OtpPurpose::Registration, null);
        $first = $this->lastCodeFor(self::MOBILE);

        $this->travel((int) setting('otp.resend_cooldown_seconds') + 1)->seconds();
        $this->otp()->issue(self::MOBILE, OtpPurpose::Registration, null);
        $second = $this->lastCodeFor(self::MOBILE);

        if ($first !== $second) {
            $this->assertFalse($this->otp()->verify(self::MOBILE, OtpPurpose::Registration, $first));
        }
        $this->assertTrue($this->otp()->verify(self::MOBILE, OtpPurpose::Registration, $second));
    }

    public function test_resend_cooldown_is_enforced(): void
    {
        $this->otp()->issue(self::MOBILE, OtpPurpose::Registration, null);

        try {
            $this->otp()->issue(self::MOBILE, OtpPurpose::Registration, null);
            $this->fail('Expected throttling.');
        } catch (OtpThrottled $e) {
            $this->assertGreaterThan(0, $e->retryAfterSeconds);
        }
    }

    public function test_hourly_limit_per_mobile(): void
    {
        $limit = (int) setting('otp.max_per_mobile_per_hour');
        $cooldown = (int) setting('otp.resend_cooldown_seconds');

        for ($i = 0; $i < $limit; $i++) {
            $this->otp()->issue(self::MOBILE, OtpPurpose::Registration, null);
            $this->travel($cooldown + 1)->seconds();
        }

        $this->expectException(OtpThrottled::class);
        $this->otp()->issue(self::MOBILE, OtpPurpose::Registration, null);
    }

    public function test_hourly_limit_per_ip(): void
    {
        $limit = (int) setting('otp.max_per_ip_per_hour');

        for ($i = 0; $i < $limit; $i++) {
            $this->otp()->issue('0912'.str_pad((string) $i, 7, '0', STR_PAD_LEFT), OtpPurpose::Registration, '10.9.9.9');
        }

        $this->expectException(OtpThrottled::class);
        $this->otp()->issue('09351234567', OtpPurpose::Registration, '10.9.9.9');
    }

    public function test_undelivered_code_sends_no_sms(): void
    {
        $this->otp()->issue(self::MOBILE, OtpPurpose::PasswordReset, null, deliver: false);

        $this->assertNull($this->sms->latestFor(self::MOBILE));
        $this->assertSame(1, OtpCode::count());
        $this->assertSame(0, SmsMessage::count());
    }
}
