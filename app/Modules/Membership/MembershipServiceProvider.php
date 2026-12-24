<?php

namespace App\Modules\Membership;

use App\Modules\Membership\Console\ExpireCreditsCommand;
use App\Modules\Membership\Console\RemindExpiringCommand;
use App\Modules\Membership\Listeners\CompletePurchaseAfterPayment;
use App\Modules\Membership\Listeners\StartTrial;
use App\Modules\Membership\Livewire\MembershipPage;
use App\Modules\Membership\Livewire\MyCredits;
use App\Modules\Wallet\Events\PaymentSucceeded;
use Illuminate\Auth\Events\Registered;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/** Trial, package, membership periods and the introduction credit ledger. */
class MembershipServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(Registered::class, StartTrial::class);
        Event::listen(PaymentSucceeded::class, CompletePurchaseAfterPayment::class);

        Livewire::component('membership.credits', MyCredits::class);
        Livewire::component('membership.page', MembershipPage::class);

        Route::middleware(['web', 'auth', 'active', 'role:member'])->group(function () {
            Route::get('/credits', MyCredits::class)->name('credits');
            Route::get('/membership', MembershipPage::class)->name('membership');
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ExpireCreditsCommand::class, RemindExpiringCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('credits:expire')->hourly()->withoutOverlapping()->onOneServer();
            $schedule->command('memberships:remind')->dailyAt('10:00')->onOneServer();
        });
    }
}
