<?php

namespace App\Modules\Messaging;

use App\Modules\Messaging\Listeners\ConversationLifecycle;
use App\Modules\Messaging\Livewire\ConversationView;
use App\Modules\Messaging\Livewire\Inbox;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Policies\ConversationPolicy;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class MessagingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Conversation::class, ConversationPolicy::class);
        Event::subscribe(ConversationLifecycle::class);

        Livewire::component('messaging.inbox', Inbox::class);
        Livewire::component('messaging.conversation', ConversationView::class);

        Route::middleware(['web', 'auth', 'active', 'role:member'])->group(function () {
            Route::get('/messages', Inbox::class)->name('messages.index');
            Route::get('/messages/{conversation}', ConversationView::class)->whereNumber('conversation')->name('messages.show');
        });
    }
}
