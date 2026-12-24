<?php

namespace App\Modules\Accounts\Http\Controllers;

use App\Modules\Accounts\Enums\LoginOutcome;
use App\Modules\Accounts\Services\SocialLoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/** Google OAuth (Socialite, state-checked). Routes exist only when Google is configured. */
class GoogleAuthController
{
    private const INTENT = 'oauth.google.intent';

    /** Guest: sign in with an already-linked Google account. */
    public function redirectForLogin(Request $request): SymfonyRedirect
    {
        $request->session()->put(self::INTENT, ['action' => 'login']);

        return Socialite::driver('google')->scopes(['openid', 'email'])->redirect();
    }

    /** Signed-in user: link Google to the current account. */
    public function redirectForLink(Request $request): SymfonyRedirect
    {
        $request->session()->put(self::INTENT, ['action' => 'link', 'user_id' => $request->user()->id]);

        return Socialite::driver('google')->scopes(['openid', 'email'])->redirect();
    }

    public function callback(Request $request, SocialLoginService $social): RedirectResponse
    {
        $intent = $request->session()->pull(self::INTENT);
        if (! in_array($intent['action'] ?? null, ['login', 'link'], true)) {
            return redirect()->route('login')->with('error', 'درخواست ورود معتبر نیست. دوباره تلاش کنید.');
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable) {
            // Invalid state, user cancelled, or Google unreachable.
            return $this->back($intent, 'ارتباط با گوگل انجام نشد. دوباره تلاش کنید.');
        }

        $id = $google->getId();
        if ((! is_string($id) && ! is_int($id)) || trim((string) $id) === '') {
            return $this->back($intent, 'شناسه حساب گوگل دریافت نشد. دوباره تلاش کنید.');
        }
        $googleId = (string) $id;

        if (($intent['action'] ?? null) === 'link') {
            $user = $request->user();
            if ($user === null || $user->id !== ($intent['user_id'] ?? null)) {
                return redirect()->route('login');
            }

            try {
                $social->link($user, 'google', $googleId, $google->getEmail());
            } catch (InvalidArgumentException $e) {
                return redirect()->route('account.security')->with('error', $e->getMessage() === 'already_linked_elsewhere'
                    ? 'این حساب گوگل به حساب دیگری در هم‌مانا متصل است.'
                    : 'یک حساب گوگل دیگر به حساب شما متصل است؛ ابتدا آن را جدا کنید.');
            }

            return redirect()->route('account.security')->with('status', 'حساب گوگل متصل شد. از این پس می‌توانید با گوگل وارد شوید.');
        }

        if ($request->user() !== null) {
            return redirect($request->user()->homeRoute());
        }

        return match ($social->login('google', $googleId)) {
            LoginOutcome::Success => redirect()->intended($request->user()->homeRoute()),
            LoginOutcome::Suspended => $this->back($intent, 'حساب شما تعلیق شده است. برای پیگیری با پشتیبانی تماس بگیرید.'),
            LoginOutcome::Deactivated => $this->back($intent, 'این حساب غیرفعال است.'),
            default => $this->back($intent, 'هیچ حسابی در هم‌مانا به این حساب گوگل متصل نیست. ابتدا با شماره موبایل وارد شوید و از صفحه «امنیت حساب» گوگل را متصل کنید.'),
        };
    }

    public function unlink(Request $request, SocialLoginService $social): RedirectResponse
    {
        if (! Hash::check((string) $request->input('password'), $request->user()->password)) {
            return redirect()->route('account.security')->with('error', 'برای جدا کردن حساب گوگل، رمز عبور درست را وارد کنید.');
        }

        $social->unlink($request->user(), 'google');

        return redirect()->route('account.security')->with('status', 'اتصال حساب گوگل برداشته شد.');
    }

    private function back(?array $intent, string $message): RedirectResponse
    {
        return ($intent['action'] ?? null) === 'link'
            ? redirect()->route('account.security')->with('error', $message)
            : redirect()->route('login')->with('error', $message);
    }
}
