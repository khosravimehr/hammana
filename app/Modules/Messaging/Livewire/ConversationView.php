<?php

namespace App\Modules\Messaging\Livewire;

use App\Modules\Introductions\Exceptions\IntroductionRefused;
use App\Modules\Introductions\Services\IntroductionService;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Services\RelationshipService;
use App\Modules\Messaging\Exceptions\MessageRefused;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Modules\Messaging\Services\MessagingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** A conversation. Every request (including Livewire updates and polling) re-checks access. */
#[Layout('components.layouts.app')]
class ConversationView extends Component
{
    #[Locked]
    public int $conversationId;

    public string $body = '';

    public bool $showEnd = false;

    #[Locked]
    public ?string $notice = null;

    #[Locked]
    public string $noticeTone = 'danger';

    public function mount(Conversation $conversation): void
    {
        $this->conversationId = $conversation->id;
        $this->conversation();
    }

    public function send(MessagingService $messaging): void
    {
        $this->notice = null;
        try {
            $messaging->send($this->conversation(), Auth::user(), $this->body);
            $this->body = '';
        } catch (MessageRefused $e) {
            $this->notice = $e->userMessage();
        }
    }

    public function endIntroduction(IntroductionService $introductions): void
    {
        $this->showEnd = false;
        try {
            $introductions->withdraw($this->conversation()->introduction, Auth::user());
            [$this->notice, $this->noticeTone] = ['آشنایی پایان یافت. سابقه گفت‌وگو برای شما باقی می‌ماند.', 'success'];
        } catch (IntroductionRefused $e) {
            $this->notice = $e->userMessage();
        }
    }

    public function block(RelationshipService $relationships)
    {
        $c = $this->conversation();
        $relationships->block(Auth::user(), $c->otherId(Auth::id()));
        session()->flash('status', 'این عضو مسدود شد و آشنایی بسته شد.');

        return $this->redirect(route('messages.index'));
    }

    public function render(MessagingService $messaging)
    {
        $conversation = $this->conversation();
        $messaging->markRead($conversation, Auth::user());
        $other = MemberProfile::with('user')->where('user_id', $conversation->otherId(Auth::id()))->first();

        return view('messaging.conversation', [
            'conversation' => $conversation,
            'other' => $other,
            'messages' => Message::where('conversation_id', $conversation->id)->orderByDesc('id')->limit(100)->get()->reverse()->values(),
            'me' => Auth::id(),
        ])->title('گفت‌وگو با '.($other?->user->first_name ?? ''));
    }

    private function conversation(): Conversation
    {
        $conversation = Conversation::with('introduction')->find($this->conversationId);
        abort_if($conversation === null || Gate::denies('view', $conversation), 404);

        return $conversation;
    }
}
