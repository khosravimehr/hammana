<?php

namespace Tests\Feature\Wallet;

use App\Modules\Wallet\Contracts\PaymentGateway;
use App\Modules\Wallet\Enums\PaymentStatus;
use App\Modules\Wallet\Enums\WalletTxType;
use App\Modules\Wallet\Exceptions\InsufficientFunds;
use App\Modules\Wallet\Gateways\FakeGateway;
use App\Modules\Wallet\Gateways\GatewayException;
use App\Modules\Wallet\Gateways\ZarinpalGateway;
use App\Modules\Wallet\Livewire\WalletPage;
use App\Modules\Wallet\Models\PaymentTransaction;
use App\Modules\Wallet\Models\WalletTransaction;
use App\Modules\Wallet\Services\PaymentService;
use App\Modules\Wallet\Services\WalletAdminService;
use App\Modules\Wallet\Services\WalletLedger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    private function startDeposit($user, int $toman = 500_000): PaymentTransaction
    {
        Livewire::actingAs($user)->test(WalletPage::class)->set('amount', (string) $toman)->call('deposit')->assertRedirectContains('/_dev/bank/');

        return PaymentTransaction::latest('id')->first();
    }

    public function test_successful_deposit_is_credited_exactly_once(): void
    {
        $user = $this->member();
        $payment = $this->startDeposit($user);
        $this->assertSame(PaymentStatus::Redirected, $payment->status);
        $this->assertSame(5_000_000, $payment->amount_rial);

        $callback = FakeGateway::settle($payment->authority, paid: true);
        $this->get($callback)->assertRedirect(route('wallet'))->assertSessionHas('status');
        $this->get($callback)->assertRedirect(route('wallet'));   // replayed callback

        $payment->refresh();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertNotNull($payment->gateway_ref);
        $this->assertSame(5_000_000, app(WalletLedger::class)->balance($user->id));
        $this->assertSame(1, WalletTransaction::where('idempotency_key', "payment:{$payment->uuid}")->count());
    }

    public function test_a_forged_success_callback_is_not_trusted(): void
    {
        $user = $this->member();
        $payment = $this->startDeposit($user);

        $this->get(route('payments.callback', 'fake').'?'.http_build_query(['Authority' => $payment->authority, 'Status' => 'OK']));

        $this->assertNotSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame(0, app(WalletLedger::class)->balance($user->id));
    }

    public function test_cancelled_payment_credits_nothing(): void
    {
        $user = $this->member();
        $payment = $this->startDeposit($user);

        $this->get(FakeGateway::settle($payment->authority, paid: false))->assertSessionHas('error');

        $this->assertSame(PaymentStatus::Cancelled, $payment->fresh()->status);
        $this->assertSame(0, app(WalletLedger::class)->balance($user->id));
    }

    public function test_deposit_amount_limits(): void
    {
        Livewire::actingAs($this->member())->test(WalletPage::class)
            ->set('amount', '500')->call('deposit')->assertHasErrors('amount')
            ->set('amount', '999999999')->call('deposit')->assertHasErrors('amount');
        $this->assertSame(0, PaymentTransaction::count());
    }

    public function test_reconciliation_settles_lost_callbacks_and_expires_stale_payments(): void
    {
        $user = $this->member();
        $paid = $this->startDeposit($user);
        FakeGateway::settle($paid->authority, paid: true);   // bank paid, callback never arrived
        $abandoned = $this->startDeposit($user, 200_000);

        $this->travel(20)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->assertSame(PaymentStatus::Paid, $paid->fresh()->status);
        $this->assertSame(PaymentStatus::Redirected, $abandoned->fresh()->status);

        $this->travel(2)->days();
        $this->artisan('payments:reconcile')->assertSuccessful();
        // Final and unpaid: expired, or failed when the bank no longer knows the authority.
        $this->assertTrue($abandoned->fresh()->status->isFinal());
        $this->assertNotSame(PaymentStatus::Paid, $abandoned->fresh()->status);
        $this->assertSame(5_000_000, app(WalletLedger::class)->balance($user->id));
    }

    public function test_unknown_callback_is_handled(): void
    {
        $this->get(route('payments.callback', 'fake').'?Authority=NOPE&Status=OK')->assertRedirect(route('wallet'))->assertSessionHas('error');
        $this->get(route('payments.callback', 'zarinpal').'?Authority=NOPE')->assertRedirect(route('wallet'));
    }

    public function test_zarinpal_adapter(): void
    {
        $gateway = new ZarinpalGateway(['merchant_id' => 'MID', 'api_url' => 'https://pg.test/v4', 'startpay_url' => 'https://pg.test/StartPay', 'timeout' => 5]);
        $payment = PaymentTransaction::create(['user_id' => $this->member()->id, 'purpose' => 'deposit', 'amount_rial' => 1_000_000, 'gateway' => 'zarinpal']);

        Http::fake(['pg.test/v4/request.json' => Http::sequence()
            ->push(['data' => ['code' => 100, 'authority' => 'A000123'], 'errors' => []])
            ->push(['data' => [], 'errors' => ['code' => -9]], 422)]);
        $redirect = $gateway->initiate($payment, 'https://app.test/cb');
        $this->assertSame('https://pg.test/StartPay/A000123', $redirect->url);
        Http::assertSent(fn ($r) => $r['merchant_id'] === 'MID' && $r['amount'] === 1_000_000 && $r['currency'] === 'IRR');
        $payment->forceFill(['authority' => 'A000123'])->save();

        Http::fake(['pg.test/v4/verify.json' => Http::sequence()
            ->push(['data' => ['code' => 100, 'ref_id' => 987654, 'card_pan' => '6037-99**-****-1234']])
            ->push(['data' => ['code' => 101, 'ref_id' => 987654]])
            ->push(['data' => [], 'errors' => ['code' => -51]])
            ->push('', 502)]);
        $this->assertSame('paid', $gateway->verify($payment, ['Status' => 'OK'])->status);
        $this->assertSame('paid', $gateway->verify($payment, ['Status' => 'OK'])->status);
        $this->assertSame('failed', $gateway->verify($payment, ['Status' => 'OK'])->status);
        $this->assertSame('unknown', $gateway->verify($payment, ['Status' => 'OK'])->status);
        $this->assertSame('cancelled', $gateway->verify($payment, ['Status' => 'NOK'])->status);

        $this->expectException(GatewayException::class);
        $gateway->initiate($payment, 'https://app.test/cb');
    }

    public function test_gateway_outage_fails_cleanly(): void
    {
        config(['zaryab.payments.driver' => 'zarinpal', 'zaryab.payments.zarinpal.merchant_id' => 'MID']);
        $this->app->forgetInstance(PaymentGateway::class);
        $this->app->forgetInstance(PaymentService::class);
        Http::fake(fn () => throw new ConnectionException('down'));

        $result = app(PaymentService::class)->start($this->member(), 'deposit', 1_000_000);

        $this->assertNull($result['url']);
        $this->assertSame(PaymentStatus::Failed, $result['payment']->status);
        $this->assertSame('zarinpal_unreachable', $result['payment']->failure_code);
    }

    public function test_wallet_ledger_is_immutable_and_never_negative(): void
    {
        $user = $this->member();
        $ledger = app(WalletLedger::class);
        $tx = $ledger->credit($user->id, 1_000_000, WalletTxType::Deposit, 'k1');

        try {
            $tx->update(['amount' => 9]);
            $this->fail('Wallet row updated.');
        } catch (LogicException) {
            $this->assertSame(1_000_000, $tx->fresh()->amount);
        }

        $this->expectException(InsufficientFunds::class);
        $ledger->debit($user->id, 2_000_000, WalletTxType::Purchase, 'k2');
    }

    public function test_withdrawal_is_staff_only_and_audited(): void
    {
        $user = $this->member();
        app(WalletLedger::class)->credit($user->id, 3_000_000, WalletTxType::Deposit, 'dep');

        try {
            app(WalletAdminService::class)->recordWithdrawal($user, 1_000_000, 'واریز به شبا', $this->staff('support_operator'));
            $this->fail('Support operator recorded a withdrawal.');
        } catch (AuthorizationException) {
        }

        app(WalletAdminService::class)->recordWithdrawal($user, 1_000_000, 'واریز به شبا، پیگیری ۱۲۳۴', $this->staff('administrator'));
        $this->assertSame(2_000_000, app(WalletLedger::class)->balance($user->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'wallet.withdrawal', 'subject_id' => $user->id]);
    }

    public function test_wallet_page_and_admin_access(): void
    {
        $user = $this->member();
        app(WalletLedger::class)->credit($user->id, 1_230_000, WalletTxType::Deposit, 'd');
        $this->actingAs($user)->get('/wallet')->assertOk()->assertSee('۱۲۳٬۰۰۰ تومان');
        $this->actingAs($this->staff('support_operator'))->get('/admin/payments')->assertOk();
        $this->actingAs($this->staff('moderator'))->get('/admin/payments')->assertForbidden();
    }
}
