<?php

namespace App\Modules\Referrals;

use App\Modules\Referrals\Console\EvaluateReferralsCommand;
use App\Modules\Referrals\Listeners\ReferralListener;
use App\Modules\Referrals\Livewire\ReferralsPage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class ReferralsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::subscribe(ReferralListener::class);

        Livewire::component('referrals.page', ReferralsPage::class);

        Route::middleware(['web', 'auth', 'active', 'role:member'])->group(function () {
            Route::get('/referrals', ReferralsPage::class)->name('referrals');
        });

        if ($this->app->runningInConsole()) {
            $this->commands([EvaluateReferralsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('referrals:evaluate')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
        });
    }
}
