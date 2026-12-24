<?php

namespace App\Modules\Accounts\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sensitive admin areas (provider credentials, role assignment) need the password
 * re-entered within the last N minutes (setting security.password_confirm_minutes).
 */
class RequireRecentPassword
{
    public const SESSION_KEY = 'auth.password_confirmed_at';

    public static function isRecent(): bool
    {
        $at = (int) session(self::SESSION_KEY, 0);

        return $at > 0 && time() - $at < 60 * (int) setting('security.password_confirm_minutes');
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::isRecent()) {
            if ($request->hasHeader('X-Livewire')) {
                abort(403);
            }
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->route('password.confirm');
        }

        return $next($request);
    }
}
