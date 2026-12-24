<?php

namespace App\Modules\Accounts;

use App\Modules\Accounts\Console\CreateStaffCommand;
use App\Modules\Accounts\Console\PurgeDeletedAccountsCommand;
use App\Modules\Accounts\Http\Middleware\EnsureAccountIsActive;
use App\Modules\Accounts\Livewire\AccountSecurity;
use App\Modules\Accounts\Livewire\ForgotPassword;
use App\Modules\Accounts\Livewire\Login;
use App\Modules\Accounts\Livewire\Register;
use App\Modules\Accounts\Support\SessionExpiry;
use Illuminate\Auth\Events\Login as SignedIn;
use Illuminate\Auth\Events\Logout as SignedOut;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AccountsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Livewire::component('accounts.register', Register::class);
        Livewire::component('accounts.login', Login::class);
        Livewire::component('accounts.forgot-password', ForgotPassword::class);
        Livewire::component('accounts.security', AccountSecurity::class);

        // Re-apply on every Livewire update request (auth/can are persistent by default).
        Livewire::addPersistentMiddleware([EnsureAccountIsActive::class]);

        Route::middleware('web')->group(__DIR__.'/routes.php');

        // "This browser was signed in": lets the login page explain an ended session.
        Event::listen(SignedIn::class, fn () => Cookie::queue(SessionExpiry::MARKER, '1', 60 * 24 * 30));
        Event::listen(SignedOut::class, fn () => Cookie::queue(Cookie::forget(SessionExpiry::MARKER)));

        if ($this->app->runningInConsole()) {
            $this->commands([CreateStaffCommand::class, PurgeDeletedAccountsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('accounts:purge-deleted')->dailyAt('03:30')->withoutOverlapping()->onOneServer();
        });
    }
}
