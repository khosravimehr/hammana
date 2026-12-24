<?php

namespace App\Modules\Accounts\Livewire;

use App\Modules\Accounts\Enums\OtpPurpose;
use App\Modules\Accounts\Exceptions\MobileAlreadyRegistered;
use App\Modules\Accounts\Exceptions\OtpThrottled;
use App\Modules\Accounts\Rules\IranianMobile;
use App\Modules\Accounts\Rules\PersianName;
use App\Modules\Accounts\Services\OtpService;
use App\Modules\Accounts\Services\RegistrationService;
use App\Modules\Counseling\Services\CenterApplications;
use App\Modules\Referrals\Services\ReferralService;
use App\Support\Iran\Digits;
use App\Support\Iran\Mobile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Three-step registration wizard: mobile + terms → SMS code → account details.
 * The same wizard registers counseling centers (route center.register): the account gets the
 * center role instead of the member role and opens a draft center application.
 */
#[Layout('components.layouts.auth')]
#[Title('ثبت‌نام')]
class Register extends Component
{
    #[Locked]
    public int $step = 1;

    /** member | center */
    #[Locked]
    public string $kind = 'member';

    public string $center_name = '';

    #[Locked]
    public bool $alreadyRegistered = false;

    #[Locked]
    public int $resendIn = 0;

    public string $mobile = '';

    public bool $acceptTerms = false;

    public string $code = '';

    public string $first_name = '';

    public string $last_name = '';


    public string $password = '';

    public string $password_confirmation = '';

    /** $kind comes from the route defaults: /counseling-centers/register passes "center". */
    public function mount(RegistrationService $registration, string $kind = 'member'): void
    {
        $this->kind = $kind === 'center' ? 'center' : 'member';

        // Resume at step 3 if the mobile was already proven in this session.
        $verified = $registration->verifiedMobile();
        if ($verified !== null && ! $registration->isRegistered($verified)) {
            $this->mobile = $verified;
            $this->step = 3;
        }
    }

    public function sendCode(RegistrationService $registration): void
    {
        $this->validate([
            'mobile' => ['required', 'string', new IranianMobile],
            'acceptTerms' => ['accepted'],
        ], [
            'acceptTerms.accepted' => 'برای ادامه باید قوانین و سیاست حریم خصوصی را بپذیرید.',
        ]);

        $this->mobile = Mobile::normalize($this->mobile);

        try {
            $registration->start($this->mobile, request()->ip());
        } catch (OtpThrottled $e) {
            $this->addError('mobile', 'درخواست کد بیش از حد مجاز بود. لطفاً '.Digits::toPersian($e->retryAfterSeconds).' ثانیه دیگر دوباره تلاش کنید.');

            return;
        }

        $this->code = '';
        $this->step = 2;
        $this->resendIn = (int) setting('otp.resend_cooldown_seconds');
    }

    public function resend(RegistrationService $registration, OtpService $otp): void
    {
        $this->resendIn = $otp->secondsUntilResend($this->mobile, OtpPurpose::Registration);
        if ($this->resendIn > 0) {
            return;
        }

        try {
            $registration->start($this->mobile, request()->ip());
            $this->resendIn = (int) setting('otp.resend_cooldown_seconds');
            session()->now('status', 'کد تازه ارسال شد.');
        } catch (OtpThrottled $e) {
            $this->resendIn = $e->retryAfterSeconds;
        }
    }

    public function verifyCode(RegistrationService $registration): void
    {
        $this->validate(['code' => ['required', 'string', 'max:12']], ['code.required' => 'کد تأیید را وارد کنید.']);

        if (! $registration->verifyMobile($this->mobile, $this->code)) {
            $this->addError('code', 'کد واردشده نادرست یا منقضی است.');

            return;
        }

        if ($registration->isRegistered($this->mobile)) {
            $this->alreadyRegistered = true;

            return;
        }

        $this->step = 3;
    }

    public function changeMobile(): void
    {
        $this->reset('code', 'alreadyRegistered', 'resendIn');
        $this->step = 1;
    }

    public function complete(RegistrationService $registration)
    {
        $mobile = $registration->verifiedMobile();

        if ($mobile === null || $mobile !== $this->mobile) {
            $this->changeMobile();
            $this->addError('mobile', 'مهلت تکمیل ثبت‌نام تمام شد. لطفاً دوباره شماره را تأیید کنید.');

            return null;
        }


        $data = $this->validate([
            'center_name' => [$this->kind === 'center' ? 'required' : 'nullable', 'string', 'min:3', 'max:150'],
            'first_name' => ['required', 'string', 'max:60', new PersianName],
            'last_name' => ['required', 'string', 'max:80', new PersianName],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [], [
            'first_name' => 'نام', 'last_name' => 'نام خانوادگی', 'password' => 'رمز عبور', 'center_name' => 'نام مرکز',
        ]);

        $center = $this->kind === 'center';
        try {
            $user = $registration->complete($mobile, $data, request()->ip(), request()->userAgent(),
                $center ? 'center_manager' : 'member',
                $center ? fn ($user) => app(CenterApplications::class)->openForApplicant($user, $data['center_name']) : null);
        } catch (MobileAlreadyRegistered) {
            $this->alreadyRegistered = true;
            $this->step = 2;

            return null;
        }

        Auth::login($user);
        session()->regenerate();

        return $this->redirect($center ? route('center.dashboard') : route('dashboard'));
    }

    public function render()
    {
        $verified = $this->kind === 'member' && $this->step === 3
            ? app(RegistrationService::class)->verifiedMobile() : null;

        return view('accounts.register', [
            'invited' => $verified !== null && app(ReferralService::class)->hasInvitation($verified),
            'center' => $this->kind === 'center',
            'steps' => ['شماره موبایل', 'تأیید شماره', 'اطلاعات حساب'],
        ]);
    }
}
