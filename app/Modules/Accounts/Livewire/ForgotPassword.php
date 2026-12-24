<?php

namespace App\Modules\Accounts\Livewire;

use App\Modules\Accounts\Enums\OtpPurpose;
use App\Modules\Accounts\Exceptions\OtpThrottled;
use App\Modules\Accounts\Rules\IranianMobile;
use App\Modules\Accounts\Services\OtpService;
use App\Modules\Accounts\Services\PasswordService;
use App\Support\Iran\Digits;
use App\Support\Iran\Mobile;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Password reset by SMS code. Responses never reveal whether a number is registered. */
#[Layout('components.layouts.auth')]
#[Title('بازیابی رمز عبور')]
class ForgotPassword extends Component
{
    #[Locked]
    public int $step = 1;

    #[Locked]
    public int $resendIn = 0;

    public string $mobile = '';

    public string $code = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function sendCode(PasswordService $passwords): void
    {
        $this->validate(['mobile' => ['required', 'string', new IranianMobile]]);
        $this->mobile = Mobile::normalize($this->mobile);

        try {
            $passwords->requestReset($this->mobile, request()->ip());
        } catch (OtpThrottled $e) {
            $this->addError('mobile', 'درخواست کد بیش از حد مجاز بود. لطفاً '.Digits::toPersian($e->retryAfterSeconds).' ثانیه دیگر دوباره تلاش کنید.');

            return;
        }

        $this->step = 2;
        $this->resendIn = (int) setting('otp.resend_cooldown_seconds');
    }

    public function resend(PasswordService $passwords, OtpService $otp): void
    {
        $this->resendIn = $otp->secondsUntilResend($this->mobile, OtpPurpose::PasswordReset);
        if ($this->resendIn > 0) {
            return;
        }

        try {
            $passwords->requestReset($this->mobile, request()->ip());
            $this->resendIn = (int) setting('otp.resend_cooldown_seconds');
            session()->now('status', 'اگر این شماره در هم‌مانا حساب داشته باشد، کد تازه ارسال شد.');
        } catch (OtpThrottled $e) {
            $this->resendIn = $e->retryAfterSeconds;
        }
    }

    public function resetPassword(PasswordService $passwords)
    {
        $this->validate([
            'code' => ['required', 'string', 'max:12'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], ['code.required' => 'کد تأیید را وارد کنید.'], ['password' => 'رمز عبور']);

        if (! $passwords->reset($this->mobile, $this->code, $this->password)) {
            $this->reset('password', 'password_confirmation');
            $this->addError('code', 'کد واردشده نادرست یا منقضی است.');

            return null;
        }

        session()->flash('status', 'رمز عبور تغییر کرد. اکنون با رمز تازه وارد شوید.');

        return $this->redirect(route('login'));
    }

    public function changeMobile(): void
    {
        $this->reset('code', 'password', 'password_confirmation', 'resendIn');
        $this->step = 1;
    }

    public function render()
    {
        return view('accounts.forgot-password');
    }
}
