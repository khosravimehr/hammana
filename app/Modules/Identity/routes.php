<?php

use App\Modules\Identity\Livewire\IdentityCenter;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'active', 'role:member'])->group(function () {
    Route::get('/identity', IdentityCenter::class)->name('identity');
});
