<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers for every web response (docs/SECURITY.md §2).
 *
 * The Content-Security-Policy allows scripts and <style> blocks only from this origin or
 * with the per-request nonce (Vite and Livewire add it automatically). 'unsafe-eval' is
 * needed by Alpine.js, which evaluates its directive expressions at runtime; inline
 * event handlers and injected <script> tags are still blocked.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), interest-cohort=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $this->policy($nonce));
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Authenticated pages contain private data: never cache them in shared caches.
        if ($request->user() !== null) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        // The Vite dev server (npm run dev) serves assets from another origin, locally only.
        $dev = '';
        $devConnect = '';
        if (app()->environment('local') && is_file(public_path('hot'))) {
            $dev = ' '.rtrim((string) file_get_contents(public_path('hot')));
            $devConnect = $dev.' '.preg_replace('#^http#', 'ws', trim($dev));
        }

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' 'unsafe-eval'{$dev}",
            "style-src 'self' 'nonce-{$nonce}'{$dev}",
            "style-src-attr 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self'{$dev}",
            "connect-src 'self'{$devConnect}",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
