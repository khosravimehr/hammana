<?php

namespace App\Modules\Accounts\Http\Controllers;

use App\Modules\Accounts\Http\Middleware\RequireRecentPassword;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class ConfirmPasswordController
{
    public function show(): View
    {
        return view('accounts.confirm-password');
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $request->validate(['password' => ['required', 'string']], ['password.required' => 'رمز عبور را وارد کنید.']);

        $key = 'confirm-password:'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['password' => 'تلاش‌های نادرست زیاد بود. چند دقیقه دیگر دوباره تلاش کنید.']);
        }

        if (! Hash::check($request->input('password'), $request->user()->password)) {
            RateLimiter::hit($key, 300);
            $audit->log('auth.password_confirm_failed', $request->user(), [], $request->user());

            return back()->withErrors(['password' => 'رمز عبور نادرست است.']);
        }

        RateLimiter::clear($key);
        $request->session()->put(RequireRecentPassword::SESSION_KEY, time());

        return redirect()->intended($request->user()->homeRoute());
    }
}
