<?php

namespace App\Modules\Members;

use App\Modules\Members\Livewire\Favorites;
use App\Modules\Members\Livewire\ProfileEditor;
use App\Modules\Members\Models\ProfilePhoto;
use App\Modules\Members\Policies\ProfilePhotoPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class MembersServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(ProfilePhoto::class, ProfilePhotoPolicy::class);

        Livewire::component('members.profile-editor', ProfileEditor::class);
        Livewire::component('members.favorites', Favorites::class);

        Route::middleware('web')->group(__DIR__.'/routes.php');
    }
}
