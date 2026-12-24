<?php

namespace App\Modules\Notifications\Livewire;

use App\Support\Livewire\WithZaryabPagination;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('اعلان‌ها')]
class NotificationCenter extends Component
{
    use WithZaryabPagination;

    public function markAllRead(): void
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);
    }

    /** Opens a notification's link after marking it read (only the user's own notifications). */
    public function open(string $id)
    {
        $notification = Auth::user()->notifications()->whereKey($id)->first() ?? abort(404);
        $notification->markAsRead();
        $url = $notification->data['url'] ?? null;

        // Only same-site links are followed.
        return is_string($url) && str_starts_with($url, url('/')) ? $this->redirect($url) : null;
    }

    public function render()
    {
        return view('notifications.center', [
            'notifications' => Auth::user()->notifications()->latest()->paginate(20),
            'unread' => Auth::user()->unreadNotifications()->count(),
        ]);
    }
}
