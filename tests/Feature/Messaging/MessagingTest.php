<?php

namespace Tests\Feature\Messaging;

use App\Models\User;
use App\Modules\Introductions\Models\IntroductionRequest;
use App\Modules\Introductions\Services\IntroductionService;
use App\Modules\Membership\Enums\LotKind;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Messaging\Livewire\ConversationView;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class MessagingTest extends TestCase
{
    private function ready(string $gender, array $attributes = []): User
    {
        $user = $this->completeMember($attributes, $gender);
        $this->verifyIdentity($user);
        app(MembershipService::class)->extend($user->id, 60, 'admin', 'test', $user->id);
        app(CreditLedger::class)->grant($user->id, LotKind::Paid, 5, null, 'c:'.$user->id);

        return $user;
    }

    /** @return array{0: User, 1: User, 2: Conversation} */
    private function introduced(): array
    {
        $a = $this->ready('female', ['first_name' => 'سارا']);
        $b = $this->ready('male', ['first_name' => 'کاوه']);
        $request = app(IntroductionService::class)->send($a, $b)['request'];
        app(IntroductionService::class)->accept($request, $b);

        return [$a, $b, Conversation::where('introduction_request_id', $request->id)->firstOrFail()];
    }

    public function test_accepting_opens_a_private_conversation(): void
    {
        [$a, $b, $conversation] = $this->introduced();

        $this->actingAs($a)->get('/messages')->assertOk()->assertSee('کاوه');

        Livewire::actingAs($a)->test(ConversationView::class, ['conversation' => $conversation])
            ->set('body', 'سلام، خوشحالم از آشنایی.')->call('send')->assertSet('notice', null)->assertSet('body', '');

        $message = Message::sole();
        $this->assertSame('سلام، خوشحالم از آشنایی.', $message->body);
        $this->assertStringNotContainsString('خوشحالم', DB::table('messages')->value('body'), 'Bodies are encrypted at rest.');
        $this->assertNull($message->read_at);
        $this->assertSame(1, $b->notifications()->where('data->kind', 'message')->count());

        // The recipient opens the conversation: read receipt.
        $this->actingAs($b)->get('/messages/'.$conversation->id)->assertOk()->assertSee('سلام، خوشحالم از آشنایی.');
        $this->assertNotNull($message->fresh()->read_at);
    }

    public function test_only_participants_can_open_or_write(): void
    {
        [$a, , $conversation] = $this->introduced();
        $outsider = $this->ready('male');

        $this->actingAs($outsider)->get('/messages/'.$conversation->id)->assertNotFound();
        $this->actingAs($this->staff('super_admin'))->get('/messages/'.$conversation->id)->assertForbidden(); // not a member
        Livewire::actingAs($outsider)->test(ConversationView::class, ['conversation' => $conversation])->assertNotFound();
        $this->assertSame(0, Message::count());
    }

    public function test_contact_details_and_flooding_are_refused(): void
    {
        [$a, , $conversation] = $this->introduced();
        $view = Livewire::actingAs($a)->test(ConversationView::class, ['conversation' => $conversation]);

        $view->set('body', 'شماره من ۰۹۱۲۳۴۵۶۷۸۹ است')->call('send')->assertSet('notice', fn ($n) => str_contains((string) $n, 'شماره تماس'));
        $this->assertSame(0, Message::count());

        app(Settings::class)->set('messaging.block_contact_details', false);
        $view->set('body', 'شماره من ۰۹۱۲۳۴۵۶۷۸۹ است')->call('send')->assertSet('notice', null);

        app(Settings::class)->set('messaging.max_per_minute', 3);
        for ($i = 0; $i < 3; $i++) {
            $view->set('body', 'پیام '.$i)->call('send');
        }
        $view->assertSet('notice', fn ($n) => str_contains((string) $n, 'سریع'));
    }

    public function test_message_alerts_are_throttled(): void
    {
        [$a, $b, $conversation] = $this->introduced();
        $view = Livewire::actingAs($a)->test(ConversationView::class, ['conversation' => $conversation]);

        foreach (['یک', 'دو', 'سه'] as $text) {
            $view->set('body', $text)->call('send');
        }

        $this->assertSame(1, $b->notifications()->where('data->kind', 'message')->count());
        $this->assertSame(1, collect($this->sms->messages())->where('mobile', $b->mobile)->filter(fn ($m) => str_contains($m['text'], 'پیام تازه'))->count());
    }

    public function test_ending_the_introduction_makes_the_conversation_read_only(): void
    {
        [$a, $b, $conversation] = $this->introduced();
        Livewire::actingAs($a)->test(ConversationView::class, ['conversation' => $conversation])->set('body', 'سلام')->call('send');

        Livewire::actingAs($b)->test(ConversationView::class, ['conversation' => $conversation])->call('endIntroduction');

        $this->assertFalse($conversation->fresh()->isOpen());
        $this->assertSame('withdrawn', IntroductionRequest::first()->status->value);
        Livewire::actingAs($a)->test(ConversationView::class, ['conversation' => $conversation])
            ->assertSee('سلام')->set('body', 'هنوز هستی؟')->call('send')
            ->assertSet('notice', fn ($n) => str_contains((string) $n, 'پایان یافته'));
    }

    public function test_blocking_from_the_conversation_closes_it(): void
    {
        [$a, , $conversation] = $this->introduced();

        Livewire::actingAs($a)->test(ConversationView::class, ['conversation' => $conversation])->call('block')->assertRedirect(route('messages.index'));

        $this->assertFalse($conversation->fresh()->isOpen());
        $this->assertSame('closed', IntroductionRequest::first()->status->value);
    }
}
