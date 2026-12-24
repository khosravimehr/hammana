<?php

use App\Modules\Accounts\Http\Controllers\ConfirmPasswordController;
use App\Modules\Accounts\Http\Controllers\GoogleAuthController;
use App\Modules\Accounts\Http\Controllers\LegalDocumentController;
use App\Modules\Accounts\Http\Controllers\LegalReviewController;
use App\Modules\Accounts\Http\Controllers\LogoutController;
use App\Modules\Accounts\Http\Controllers\SessionPingController;
use App\Modules\Accounts\Livewire\AccountSecurity;
use App\Modules\Accounts\Livewire\ForgotPassword;
use App\Modules\Accounts\Livewire\Login;
use App\Modules\Accounts\Livewire\Register;
use Illuminate\Support\Facades\Route;

Route::get('/terms', [LegalDocumentController::class, 'terms'])->name('legal.terms');
Route::get('/privacy', [LegalDocumentController::class, 'privacy'])->name('legal.privacy');

Route::middleware('guest')->group(function () {
    Route::get('/register', Register::class)->name('register');
    Route::get('/counseling-centers/register', Register::class)->defaults('kind', 'center')->name('center.register');
    Route::get('/login', Login::class)->name('login');
    Route::get('/forgot-password', ForgotPassword::class)->name('password.request');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', LogoutController::class)->name('logout');
    Route::post('/session/ping', SessionPingController::class)->middleware('throttle:20,1')->name('session.ping');
    Route::get('/account/security', AccountSecurity::class)->name('account.security');
    Route::get('/confirm-password', [ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:10,1')->name('password.confirm.store');
    Route::get('/legal/review', [LegalReviewController::class, 'show'])->name('legal.review');
    Route::post('/legal/review', [LegalReviewController::class, 'accept'])->name('legal.accept');
});

// Optional Google sign-in: routes exist only when credentials are configured.
if (config('zaryab.google.enabled')) {
    Route::middleware('throttle:20,1')->group(function () {
        Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirectForLogin'])->middleware('guest')->name('auth.google');
        Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
        Route::middleware(['auth', 'active'])->group(function () {
            Route::get('/account/google/link', [GoogleAuthController::class, 'redirectForLink'])->name('auth.google.link');
            Route::post('/account/google/unlink', [GoogleAuthController::class, 'unlink'])->name('auth.google.unlink');
        });
    });
}
