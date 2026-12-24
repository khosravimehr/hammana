<?php

use App\Modules\Members\Http\Controllers\DashboardController;
use App\Modules\Members\Http\Controllers\PhotoController;
use App\Modules\Members\Livewire\Favorites;
use App\Modules\Members\Livewire\ProfileEditor;
use App\Modules\Moderation\Http\Controllers\WarningController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/warnings/{warning}/acknowledge', [WarningController::class, 'acknowledge'])->whereNumber('warning')->name('warnings.acknowledge');

    Route::get('/profile', ProfileEditor::class)->middleware('role:member')->name('profile.edit');
    Route::get('/favorites', Favorites::class)->middleware('role:member')->name('favorites');

    // Authorized image endpoint (ProfilePhotoPolicy); the uuid is the only identifier exposed.
    Route::get('/photos/{photo}/{variant?}', PhotoController::class)
        ->whereUuid('photo')->whereIn('variant', ['full', 'thumb'])
        ->middleware('throttle:240,1')
        ->name('photos.show');
});
