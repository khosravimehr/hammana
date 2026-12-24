<?php

namespace App\Modules\Family\Livewire;

use App\Models\User;
use App\Modules\Accounts\Enums\OtpPurpose;
use App\Modules\Accounts\Exceptions\OtpThrottled;
use App\Modules\Accounts\Services\OtpService;
use App\Modules\Family\Services\FamilyService;
use App\Support\Iran\Digits;
use App\Support\Iran\Mobile;
use App\Support\KeyedHash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Accepting a family invitation. A relative proves the invited mobile with an OTP; a new
 * relative gets a lightweight account (role "family", no member role) to sign in with.
 */
#[Layout('components.layouts.auth')]
#[Title('پذیرش دعوت خانواده')]
class FamilyJoin extends Component
{
    #[Locked]
    public string $token;

    #[Locked]
    public int $step = 1;

    public string $mobile = '';

    public string $code = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
    }

    public function acceptAsCurrentUser(FamilyService $family)
    {
        abort_unless(Auth::check(), 403);

        return $this->finish($family, Auth::user());
    }

    public function sendCode(OtpService $otp): void
    {
        $invitation = $this->invitation();
        $mobile = Mobile::normalize($this->mobile);

        if ($mobile === null || ! hash_equals($invitation->mobile_hash, KeyedHash::make('family-mobile', $mobile))) {
            $this->addError('mobile', 'این دعوت برای شماره دیگری ارسال شده است.');

            return;
        }

        try {
            $otp->issue($mobile, OtpPurpose::FamilyJoin, request()->ip());
        } catch (OtpThrottled $e) {
            $this->addError('mobile', 'درخواست کد بیش از حد مجاز بود. '.Digits::toPersian($e->retryAfterSeconds).' ثانیه دیگر تلاش کنید.');

            return;
        }

        $this->mobile = $mobile;
        $this->step = 2;
    }

    public function verifyCode(OtpService $otp, FamilyService $family)
    {
        if (! $otp->verify($this->mobile, OtpPurpose::FamilyJoin, Digits::toLatin($this->code))) {
            $this->addError('code', 'کد واردشده نادرست یا منقضی است.');

            return null;
        }

        session()->put('family_join_mobile', $this->mobile);

        if (User::where('mobile', $this->mobile)->exists()) {
            // An existing account must sign in normally, then open the link again.
            session()->put('url.intended', route('family.join', $this->token));
            $this->step = 4;

            return null;
        }

        $this->step = 3;

        return null;
    }

    public function createAccount(FamilyService $family)
    {
        abort_unless(session('family_join_mobile') === $this->mobile && $this->step === 3, 403);
        $this->validate(['password' => ['required', 'confirmed', Password::defaults()]], [], ['password' => 'رمز عبور']);

        $invitation = $this->invitation();
        $user = new User([
            'mobile' => $this->mobile,
            'first_name' => $invitation->name,
            'last_name' => '',
            'password' => $this->password,
        ]);
        $user->forceFill(['mobile_verified_at' => now(), 'password_changed_at' => now()])->save();

        Auth::login($user);
        session()->regenerate();
        session()->forget('family_join_mobile');

        return $this->finish($family, $user);
    }

    public function render()
    {
        return view('family.join', ['invitation' => app(FamilyService::class)->findInvitation($this->token)]);
    }

    private function finish(FamilyService $family, User $user)
    {
        try {
            $family->accept($this->invitation(), $user);
        } catch (InvalidArgumentException) {
            $this->addError('mobile', 'این دعوت برای شماره حساب شما نیست.');

            return null;
        }

        session()->flash('status', 'دعوت پذیرفته شد.');

        return $this->redirect(route('family.index'));
    }

    private function invitation()
    {
        return app(FamilyService::class)->findInvitation($this->token) ?? abort(404);
    }
}
