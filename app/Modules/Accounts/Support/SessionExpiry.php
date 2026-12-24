<?php

namespace App\Modules\Accounts\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a member sees when their session has really ended (inactivity), instead of
 * Laravel's bare 419 page or Livewire's English "page expired" dialog.
 *
 * A small marker cookie says "this browser was signed in" (no identity in it), so the
 * login page can explain that the session ended rather than greeting a first visit.
 */
class SessionExpiry
{
    public const MARKER = 'zaryab_signed_in';

    public const EXPIRED = 'نشست شما به دلیل مدتی عدم فعالیت به پایان رسید. لطفاً دوباره وارد شوید؛ پس از ورود به همان صفحه برمی‌گردید.';

    public const STALE = 'این صفحه مدتی باز مانده بود و اعتبار فرمش تمام شد. اطلاعات واردشده حفظ شده است؛ لطفاً دوباره ارسال کنید.';

    /** Never flashed back into forms, matching the exception handler's dontFlash list. */
    public const SENSITIVE = ['_token', 'password', 'password_confirmation', 'current_password', 'code', 'national_id'];

    /** Where the auth middleware sends guests; explains the redirect when a session just ended. */
    public static function loginUrl(Request $request): string
    {
        if ($request->cookie(self::MARKER) !== null) {
            $request->session()->flash('warning', self::EXPIRED);
            Cookie::queue(Cookie::forget(self::MARKER));
        }

        return route('login');
    }

    /** A request whose CSRF token no longer matches the session (HTTP 419). */
    public static function render(Request $request): Response
    {
        // Livewire and fetch calls: a small JSON answer; the page script saves what the
        // member typed and reloads, which leads to the login page when signed out.
        if ($request->hasHeader('X-Livewire') || $request->expectsJson()) {
            return response()->json(['message' => self::EXPIRED, 'session_expired' => true], 419);
        }

        $previous = self::safePrevious($request);

        if ($request->user() === null) {
            if ($request->routeIs('logout')) {
                return redirect()->route('home');
            }
            if ($previous !== null) {
                redirect()->setIntendedUrl($previous);
            }
            Cookie::queue(Cookie::forget(self::MARKER));

            return redirect()->route('login')->with('warning', self::EXPIRED);
        }

        // Still signed in, but the page was opened before the token changed (for example
        // after signing in again in another tab): go back with the input kept.
        return redirect()->to($previous ?? $request->user()->homeRoute())
            ->withInput($request->except(self::SENSITIVE))
            ->with('error', self::STALE);
    }

    /** The same-origin page the request came from, if it is safe to send the member back to. */
    private static function safePrevious(Request $request): ?string
    {
        $referer = (string) $request->headers->get('referer', '');
        $origin = $request->getSchemeAndHttpHost();
        if (! str_starts_with($referer, $origin.'/') && $referer !== $origin) {
            return null;
        }
        $path = '/'.ltrim((string) parse_url($referer, PHP_URL_PATH), '/');
        foreach (['/login', '/logout', '/register', '/livewire/', '/session/'] as $excluded) {
            if (str_starts_with($path, $excluded)) {
                return null;
            }
        }

        return $referer;
    }
}
