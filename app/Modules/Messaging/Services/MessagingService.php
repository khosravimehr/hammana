<?php

namespace App\Modules\Messaging\Services;

use App\Models\User;
use App\Modules\Introductions\Enums\IntroductionStatus;
use App\Modules\Introductions\Models\IntroductionRequest;
use App\Modules\Members\Rules\NoContactDetails;
use App\Modules\Members\Services\RelationshipService;
use App\Modules\Messaging\Exceptions\MessageRefused;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Modules\Moderation\Enums\RestrictionType;
use App\Modules\Moderation\Services\ModerationService;
use App\Modules\Notifications\Notifications\MemberNotice;
use App\Modules\Notifications\Services\SmsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

/**
 * Private messaging, only between the two members of an accepted introduction.
 * Contact details are refused by default (messaging.block_contact_details) so nothing
 * private is exposed automatically; staff have no access to conversations.
 */
class MessagingService
{
    public function __construct(
        private readonly RelationshipService $relationships,
        private readonly SmsService $sms,
        private readonly ModerationService $moderation,
    ) {}

    /** Opens (idempotently) the conversation of an accepted introduction. */
    public function open(IntroductionRequest $request): ?Conversation
    {
        if ($request->status !== IntroductionStatus::Accepted) {
            return null;
        }

        DB::table('conversations')->insertOrIgnore([
            'introduction_request_id' => $request->id,
            'user_a_id' => min($request->sender_id, $request->recipient_id),
            'user_b_id' => max($request->sender_id, $request->recipient_id),
            'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Conversation::where('introduction_request_id', $request->id)->first();
    }

    public function close(IntroductionRequest $request): void
    {
        Conversation::where('introduction_request_id', $request->id)->where('status', 'open')
            ->update(['status' => 'closed', 'closed_at' => now(), 'updated_at' => now()]);
    }

    /** Self-healing: accepted introductions always have a conversation. */
    public function ensureFor(User $user): void
    {
        IntroductionRequest::where('status', IntroductionStatus::Accepted->value)
            ->where(fn ($q) => $q->where('sender_id', $user->id)->orWhere('recipient_id', $user->id))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('conversations')->whereColumn('conversations.introduction_request_id', 'introduction_requests.id'))
            ->get()->each(fn ($r) => $this->open($r));
    }

    /** @throws MessageRefused */
    public function send(Conversation $conversation, User $sender, string $body): Message
    {
        abort_unless($conversation->involves($sender->id), 404);

        $body = trim($body);
        if ($body === '') {
            throw new MessageRefused('empty');
        }
        if (mb_strlen($body) > 2000) {
            throw new MessageRefused('long');
        }
        if (! $conversation->isOpen() || $this->relationships->blockedEitherWay($conversation->user_a_id, $conversation->user_b_id)) {
            throw new MessageRefused('closed');
        }
        if ($this->moderation->isRestricted($sender->id, RestrictionType::Messaging)) {
            throw new MessageRefused('restricted');
        }
        if ((bool) setting('messaging.block_contact_details')
            && Validator::make(['m' => $body], ['m' => [new NoContactDetails]])->fails()) {
            throw new MessageRefused('contact');
        }

        $key = 'msg:'.$sender->id;
        if (RateLimiter::tooManyAttempts($key, (int) setting('messaging.max_per_minute'))) {
            throw new MessageRefused('rate');
        }
        RateLimiter::hit($key, 60);

        $message = DB::transaction(function () use ($conversation, $sender, $body) {
            $message = Message::create(['conversation_id' => $conversation->id, 'sender_id' => $sender->id, 'body' => $body]);
            $conversation->forceFill(['last_message_at' => now()])->save();

            return $message;
        });

        $this->notifyRecipient($conversation, $sender);

        return $message;
    }

    /** Marks the other member's messages read. */
    public function markRead(Conversation $conversation, User $reader): int
    {
        return Message::where('conversation_id', $conversation->id)->where('sender_id', '!=', $reader->id)
            ->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function unreadCount(User $user): int
    {
        return Message::query()
            ->join('conversations as c', 'c.id', '=', 'messages.conversation_id')
            ->where(fn ($q) => $q->where('c.user_a_id', $user->id)->orWhere('c.user_b_id', $user->id))
            ->where('messages.sender_id', '!=', $user->id)
            ->whereNull('messages.read_at')
            ->count();
    }

    /** One in-app notice per conversation per 10 minutes; one SMS per 6 hours. */
    private function notifyRecipient(Conversation $conversation, User $sender): void
    {
        $recipient = User::find($conversation->otherId($sender->id));
        if ($recipient === null) {
            return;
        }

        if (Cache::add("msg-notice:{$conversation->id}:{$recipient->id}", 1, now()->addMinutes(10))) {
            $recipient->notify(new MemberNotice('message', "{$sender->first_name} برای شما پیام فرستاد.", route('messages.show', $conversation)));
        }
        if (Cache::add("msg-sms:{$conversation->id}:{$recipient->id}", 1, now()->addHours(6))) {
            $this->sms->sendTemplate($recipient->mobile, 'message_received', [], $recipient->id);
        }
    }
}
