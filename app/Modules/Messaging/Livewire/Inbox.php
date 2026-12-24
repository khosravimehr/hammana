<?php

namespace App\Modules\Messaging\Livewire;

use App\Modules\Members\Models\MemberProfile;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Modules\Messaging\Services\MessagingService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('گفت‌وگوها')]
class Inbox extends Component
{
    public function render(MessagingService $messaging)
    {
        $me = Auth::id();
        $messaging->ensureFor(Auth::user());

        $conversations = Conversation::where(fn ($q) => $q->where('user_a_id', $me)->orWhere('user_b_id', $me))
            ->orderByRaw('CASE WHEN last_message_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('last_message_at')->orderByDesc('id')->get();

        $others = $conversations->map(fn ($c) => $c->otherId($me))->all();
        $profiles = MemberProfile::with(['user', 'city'])->whereIn('user_id', $others)->get()->keyBy('user_id');
        $unread = Message::whereIn('conversation_id', $conversations->pluck('id'))->where('sender_id', '!=', $me)->whereNull('read_at')
            ->toBase()->selectRaw('conversation_id, count(*) as c')->groupBy('conversation_id')->pluck('c', 'conversation_id');
        $lastIds = Message::whereIn('conversation_id', $conversations->pluck('id'))->toBase()->selectRaw('max(id) as id')->groupBy('conversation_id')->pluck('id');
        $last = Message::whereIn('id', $lastIds)->get()->keyBy('conversation_id');

        return view('messaging.inbox', compact('conversations', 'profiles', 'unread', 'last', 'me'));
    }
}
