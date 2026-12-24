<?php

namespace App\Modules\Family;

use App\Modules\Family\Livewire\FamilyAccess;
use App\Modules\Family\Livewire\FamilyHome;
use App\Modules\Family\Livewire\FamilyJoin;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class FamilyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Livewire::component('family.access', FamilyAccess::class);
        Livewire::component('family.join', FamilyJoin::class);
        Livewire::component('family.home', FamilyHome::class);

        Route::middleware('web')->group(function () {
            Route::get('/family/join/{token}', FamilyJoin::class)->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1')->name('family.join');
            Route::middleware(['auth', 'active', 'role:member'])->get('/family-access', FamilyAccess::class)->name('family.access');
            Route::middleware(['auth', 'active', 'role:family'])->get('/family', FamilyHome::class)->name('family.index');
        });
    }
}
