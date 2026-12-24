<?php

namespace App\Modules\Accounts\Livewire;

use App\Modules\Accounts\Enums\LoginOutcome;
use App\Modules\Accounts\Services\LoginService;
use App\Support\Iran\Digits;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.auth')]
#[Title('ورود')]
class Login extends Component
{
    public string $login = '';

    public string $password = '';

    public bool $remember = false;

    public function authenticate(LoginService $service)
    {
        $this->validate([
            'login' => ['required', 'string', 'max:64'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'login.required' => 'شماره موبایل را وارد کنید.',
            'password.required' => 'رمز عبور را وارد کنید.',
        ]);

        $outcome = $service->attempt($this->login, $this->password, $this->remember, request()->ip());

        $this->reset('password');

        $message = match ($outcome) {
            LoginOutcome::Success => null,
            LoginOutcome::InvalidCredentials => 'شماره موبایل یا رمز عبور نادرست است.',
            LoginOutcome::Throttled => 'تلاش‌های ناموفق زیاد بود. لطفاً '
                .Digits::toPersian((string) max(1, (int) ceil($service->secondsUntilUnlocked($this->login, request()->ip()) / 60)))
                .' دقیقه دیگر دوباره تلاش کنید.',
            LoginOutcome::Suspended => 'حساب شما تعلیق شده است. برای پیگیری با پشتیبانی تماس بگیرید.',
            LoginOutcome::Deactivated => 'این حساب غیرفعال شده است. برای پیگیری با پشتیبانی تماس بگیرید.',
        };

        if ($message !== null) {
            $this->addError('login', $message);

            return null;
        }

        return $this->redirectIntended(Auth::user()->homeRoute());
    }

    public function render()
    {
        return view('accounts.login');
    }
}
