<?php

namespace App\Modules\Matching;

use App\Modules\Matching\Advisors\DeterministicAdvisor;
use App\Modules\Matching\Assessment\RulesetRepository;
use App\Modules\Matching\Console\BuildVectorsCommand;
use App\Modules\Matching\Contracts\CompatibilityAdvisor;
use App\Modules\Matching\Livewire\Discover;
use App\Modules\Matching\Livewire\MemberProfileView;
use App\Modules\Matching\Services\CompatibilityService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class MatchingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Deterministic by default; an AI-backed advisor can be bound here later.
        $this->app->bind(CompatibilityAdvisor::class, DeterministicAdvisor::class);
        // Scoped: the active rules are memoised per request/job, never across them.
        $this->app->scoped(CompatibilityService::class);
        // The compiled ruleset is cached by hash; one repository per request/job.
        $this->app->scoped(RulesetRepository::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([BuildVectorsCommand::class]);
        }

        Livewire::component('matching.discover', Discover::class);
        Livewire::component('matching.member-profile', MemberProfileView::class);

        Route::middleware(['web', 'auth', 'active', 'role:member'])->group(function () {
            Route::get('/discover', Discover::class)->name('discover');
            Route::get('/members/{profile}', MemberProfileView::class)->where('profile', '[a-z0-9]{12}')->name('members.show');
        });
    }
}
