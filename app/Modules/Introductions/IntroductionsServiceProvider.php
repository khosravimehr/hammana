<?php

namespace App\Modules\Introductions;

use App\Modules\Accounts\Events\AccountDeactivated;
use App\Modules\Accounts\Events\AccountSuspended;
use App\Modules\Introductions\Console\ExpireIntroductionsCommand;
use App\Modules\Introductions\Listeners\CloseIntroductionsOnBlock;
use App\Modules\Introductions\Listeners\CloseIntroductionsOnSuspension;
use App\Modules\Introductions\Livewire\RequestsDashboard;
use App\Modules\Introductions\Services\IntroductionService;
use App\Modules\Members\Events\MemberBlocked;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class IntroductionsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(AccountSuspended::class, CloseIntroductionsOnSuspension::class);
        Event::listen(AccountDeactivated::class, fn (AccountDeactivated $e) => app(IntroductionService::class)
            ->closeActiveFor($e->user->id, 'غیرفعال شدن حساب یکی از طرفین', causedBy: $e->user->id));
        Event::listen(MemberBlocked::class, CloseIntroductionsOnBlock::class);

        Livewire::component('introductions.dashboard', RequestsDashboard::class);

        Route::middleware(['web', 'auth', 'active', 'role:member'])->group(function () {
            Route::get('/requests', RequestsDashboard::class)->name('requests');
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ExpireIntroductionsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('introductions:expire')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
        });
    }
}
