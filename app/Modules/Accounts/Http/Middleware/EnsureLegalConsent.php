<?php

namespace App\Modules\Accounts\Http\Middleware;

use App\Modules\Accounts\Services\LegalService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After a material change to the terms or privacy policy (a version published with
 * "requires re-consent"), members and family accounts must accept it before they
 * continue. Page loads only; the review page, the legal texts, logout and account
 * closing stay reachable so the member can also decline by leaving.
 */
class EnsureLegalConsent
{
    private const ALLOWED = ['legal.review', 'legal.accept', 'legal.terms', 'legal.privacy', 'logout', 'account.security'];

    public function __construct(private readonly LegalService $legal) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $request->isMethod('GET') || $request->hasHeader('X-Livewire')
            || in_array($request->route()?->getName(), self::ALLOWED, true)
            || ! $user->hasAnyRole(['member', 'family'])
            || $this->legal->reconsentVersions() === []) {
            return $next($request);
        }

        if ($this->legal->pendingFor($user)->isNotEmpty()) {
            return redirect()->route('legal.review');
        }

        return $next($request);
    }
}
