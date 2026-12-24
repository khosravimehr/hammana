<?php

use App\Http\Middleware\SecurityHeaders;
use App\Modules\Accounts\Http\Middleware\EnsureAccountIsActive;
use App\Modules\Accounts\Http\Middleware\EnsureLegalConsent;
use App\Modules\Accounts\Http\Middleware\RequireRecentPassword;
use App\Modules\Accounts\Support\SessionExpiry;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SecurityHeaders::class, EnsureLegalConsent::class]);

        $middleware->alias([
            'active' => EnsureAccountIsActive::class,
            'password.recent' => RequireRecentPassword::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
        ]);

        $middleware->redirectGuestsTo(fn (Request $request) => SessionExpiry::loginUrl($request));
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->homeRoute() ?? route('home'));

        // Trusted proxies come from config (zaryab.ops.trusted_proxies), applied by OperationsServiceProvider.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never echo sensitive input back in validation redirects or logs.
        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password', 'code', 'national_id']);

        // An expired session (CSRF token no longer valid): never the bare 419 page.
        $exceptions->render(fn (HttpException $e, Request $request) => $e->getStatusCode() === 419 ? SessionExpiry::render($request) : null);
    })->create();
