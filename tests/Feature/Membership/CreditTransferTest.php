<?php

namespace Tests\Feature\Membership;

use App\Modules\Members\Services\RelationshipService;
use App\Modules\Membership\Enums\LotKind;
use App\Modules\Membership\Livewire\MyCredits;
use App\Modules\Membership\Models\CreditTransaction;
use App\Modules\Membership\Services\CreditLedger;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CreditTransferTest extends TestCase
{
    public function test_incoming_write_failure_rolls_back_both_balances_and_consumes_authorization(): void
    {
        $sender = $this->member();
        $receiver = $this->member();
        $this->actingAs($sender);
        $ledger = app(CreditLedger::class);
        $ledger->grant($sender->id, LotKind::Paid, 3, null, 'initial');
        $pending = $ledger->requestTransfer($receiver->mobile, 2);
        $code = $this->lastCodeFor($sender->mobile);
        Event::listen('eloquent.creating: '.CreditTransaction::class, function (CreditTransaction $entry) {
            if ($entry->type->value === 'transfer_in') {
                throw new \RuntimeException('simulated incoming failure');
            }
        });
        try {
            $ledger->transfer($receiver->mobile, 2, $pending['nonce'], $code);
            $this->fail('Incoming write should fail.');
        } catch (\RuntimeException $error) {
            $this->assertSame('simulated incoming failure', $error->getMessage());
        }
        $this->assertSame(3, $ledger->available($sender->id));
        $this->assertSame(0, $ledger->available($receiver->id));
        $this->assertDatabaseMissing('credit_transactions', ['type' => 'transfer_out']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'credits.transferred']);
        $this->expectException(ValidationException::class);
        $ledger->transfer($receiver->mobile, 2, $pending['nonce'], $code);
    }

    public function test_expired_code_and_changed_sender_do_not_authorize_a_transfer(): void
    {
        $sender = $this->member();
        $receiver = $this->member();
        $ledger = app(CreditLedger::class);
        $ledger->grant($sender->id, LotKind::Admin, 3, null, 'initial');
        $this->actingAs($sender);
        $pending = $ledger->requestTransfer($receiver->mobile, 2);
        $code = $this->lastCodeFor($sender->mobile);
        $this->actingAs($this->member());
        try {
            $ledger->transfer($receiver->mobile, 2, $pending['nonce'], $code);
            $this->fail('Authorization cannot be used by another account.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('transferCode', $e->errors());
        }
        $this->actingAs($sender);
        $this->travel((int) setting('otp.ttl_seconds') + 1)->seconds();
        $this->expectException(ValidationException::class);
        $ledger->transfer($receiver->mobile, 2, $pending['nonce'], $code);
    }

    public function test_transfer_preserves_expirations_and_only_moves_introduction_credits(): void
    {
        $sender = $this->member();
        $receiver = $this->member(['mobile' => '09121234567']);
        $ledger = app(CreditLedger::class);
        $ledger->grant($sender->id, LotKind::Paid, 4, null, 'paid');
        $ledger->grant($sender->id, LotKind::Trial, 2, now()->addDay(), 'trial');
        $page = Livewire::actingAs($sender)->test(MyCredits::class)
            ->set('recipientMobile', '۰۹۱۲۱۲۳۴۵۶۷')->set('transferAmount', '۳')
            ->call('requestTransfer')->assertHasNoErrors()->assertSee('تأیید و انتقال اعتبار');
        $code = $this->lastCodeFor($sender->mobile);
        $this->assertDatabaseHas('sms_messages', ['template' => 'otp_credit_transfer', 'body' => null]);
        $this->assertSame(6, $ledger->available($sender->id));
        $page->set('transferCode', $code === '111111' ? '222222' : '111111')->call('confirmTransfer')
            ->assertHasErrors('transferCode')->assertSet('transferCode', '');
        $page->set('recipientMobile', $this->member()->mobile)->set('transferAmount', '6')
            ->set('transferCode', $code)->call('confirmTransfer')->assertHasNoErrors()
            ->assertSee('۳ اعتبار معرفی با موفقیت منتقل شد')->assertSee('انتقال اعتبار به عضو دیگر');
        $this->assertSame(3, $ledger->available($sender->id));
        $this->assertSame(3, $ledger->available($receiver->id));
        $this->assertSame(2, CreditTransaction::where('type', 'transfer_in')->count());
        $this->assertSame(0, (int) CreditTransaction::whereIn('type', ['transfer_in', 'transfer_out'])->sum('amount'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'credits.transferred', 'subject_id' => $receiver->id]);
        $this->actingAs($receiver)->get(route('credits'))->assertSee('دریافت اعتبار از عضو دیگر')->assertDontSee($sender->mobile);
        $this->travel(2)->days();
        $this->assertSame(1, $ledger->available($receiver->id));
        $this->assertSame(3, $ledger->available($sender->id));
    }

    public function test_authorization_is_bound_to_sender_recipient_amount_and_single_use(): void
    {
        $from = $this->member();
        $to = $this->member();
        $other = $this->member();
        $this->actingAs($from);
        $ledger = app(CreditLedger::class);
        $ledger->grant($from->id, LotKind::Admin, 8, null, 'initial');
        $nonce = $ledger->requestTransfer($to->mobile, 2)['nonce'];
        $code = $this->lastCodeFor($from->mobile);
        foreach ([[$to, 3], [$other, 2], [$to, 2], [$to, 2]] as $i => [$dest, $amount]) {
            try {
                $ledger->transfer($dest->mobile, $amount, $nonce, $code);
                $this->assertSame(2, $i);
            } catch (ValidationException $e) {
                $this->assertNotSame(2, $i);
            }
        }
        $this->assertSame(6, $ledger->available($from->id));
        $this->assertSame(2, $ledger->available($to->id));
        $this->assertSame(0, $ledger->available($other->id));
    }

    public function test_cancellation_revokes_the_code_and_resend_is_throttled(): void
    {
        $sender = $this->member();
        $recipient = $this->member();
        $ledger = app(CreditLedger::class);
        $ledger->grant($sender->id, LotKind::Referral, 2, null, 'initial');
        $page = Livewire::actingAs($sender)->test(MyCredits::class)->set('recipientMobile', $recipient->mobile)
            ->set('transferAmount', '1')->call('requestTransfer')->assertHasNoErrors();
        $pending = $page->get('pendingTransfer');
        $code = $this->lastCodeFor($sender->mobile);
        $page->call('cancelTransfer')->assertSet('pendingTransfer', null)
            ->call('requestTransfer')->assertHasErrors('transferAmount');
        $this->expectException(ValidationException::class);
        $ledger->transfer($recipient->mobile, 1, $pending['nonce'], $code);
    }

    public function test_invalid_or_unfunded_requests_and_spending_before_confirmation(): void
    {
        $from = $this->member();
        $to = $this->member();
        $ledger = app(CreditLedger::class);
        $ledger->grant($from->id, LotKind::Admin, 2, null, 'initial');
        $page = Livewire::actingAs($from)->test(MyCredits::class)
            ->call('confirmTransfer')->assertHasErrors('transferAmount')
            ->set('recipientMobile', $from->mobile)->call('requestTransfer')->assertHasErrors('recipientMobile')
            ->set('recipientMobile', $to->mobile);
        foreach (['0', '-1', '1.5', '3'] as $amount) {
            $page->set('transferAmount', $amount)->call('requestTransfer')->assertHasErrors('transferAmount');
        }
        $page->set('transferAmount', '2')->call('requestTransfer')->assertHasNoErrors();
        $ledger->debit($from->id, 'other-use', 'introduction', 1);
        $page->set('transferCode', $this->lastCodeFor($from->mobile))->call('confirmTransfer')->assertHasErrors('transferAmount');
        $this->assertSame(1, $ledger->available($from->id));
        $this->assertSame(0, $ledger->available($to->id));
    }

    public function test_blocked_or_ineligible_accounts_cannot_receive_credits(): void
    {
        $from = $this->member();
        $blocked = $this->member();
        app(RelationshipService::class)->block($blocked, $from->id);
        $ledger = app(CreditLedger::class);
        $ledger->grant($from->id, LotKind::Admin, 5, null, 'initial');
        foreach ([$blocked, $this->staff('moderator'), $this->member(['status' => 'suspended']), $this->member(['mobile_verified_at' => null])] as $to) {
            $this->travel(2)->hours();
            Livewire::actingAs($from)->test(MyCredits::class)->set('recipientMobile', $to->mobile)
                ->set('transferAmount', '1')->call('requestTransfer')->assertHasNoErrors()
                ->set('transferCode', $this->lastCodeFor($from->mobile))->call('confirmTransfer')->assertHasErrors('transferAmount');
            $this->assertSame(0, $ledger->available($to->id));
        }
        $this->assertSame(5, $ledger->available($from->id));
    }
}
