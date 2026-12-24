<?php

namespace Tests\Feature\Membership;

use App\Models\User;
use App\Modules\Introductions\Exceptions\IntroductionRefused;
use App\Modules\Introductions\Services\IntroductionService;
use App\Modules\Membership\Livewire\MembershipPage;
use App\Modules\Membership\Models\CreditLot;
use App\Modules\Membership\Models\Membership;
use App\Modules\Membership\Models\MembershipPackage;
use App\Modules\Membership\Models\MembershipPurchase;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Wallet\Enums\WalletTxType;
use App\Modules\Wallet\Gateways\FakeGateway;
use App\Modules\Wallet\Models\PaymentTransaction;
use App\Modules\Wallet\Services\PaymentService;
use App\Modules\Wallet\Services\WalletLedger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Events\Registered;
use Livewire\Livewire;
use Tests\TestCase;

class MembershipTest extends TestCase
{
    private function svc(): MembershipService
    {
        return app(MembershipService::class);
    }

    private function deposit(User $u, int $rial): void
    {
        app(WalletLedger::class)->credit($u->id, $rial, WalletTxType::Deposit, 'test:'.$u->id.':'.$rial);
    }

    private function package(): MembershipPackage
    {
        return MembershipPackage::current();
    }

    public function test_registration_starts_the_trial_once(): void
    {
        $user = $this->member();
        event(new Registered($user));
        event(new Registered($user));

        $this->assertSame(1, Membership::where('user_id', $user->id)->count());
        $this->assertTrue($this->svc()->isActive($user->id));
        $this->assertSame('trial', $this->svc()->currentSource($user->id));
        $period = Membership::sole();
        $this->assertTrue($period->ends_at->between(now()->addDays(30)->subMinute(), now()->addDays(30)->addMinute()));
        $this->assertEquals($period->ends_at, CreditLot::sole()->expires_at);
        $this->assertSame(3, app(CreditLedger::class)->available($user->id));
    }

    public function test_introductions_require_an_active_membership(): void
    {
        $a = $this->completeMember(gender: 'female');
        $b = $this->completeMember(gender: 'male');
        foreach ([$a, $b] as $u) {
            $this->verifyIdentity($u);
            event(new Registered($u));
        }
        $request = app(IntroductionService::class)->send($a, $b)['request'];

        $this->travel(31)->days();
        try {
            app(IntroductionService::class)->accept($request, $b);
            $this->fail('Accepted without membership.');
        } catch (IntroductionRefused $e) {
            $this->assertContains($e->reason, ['membership_accept', 'expired']);
        }

        $c = $this->completeMember(gender: 'male');
        $this->verifyIdentity($c);
        $this->assertSame('membership', app(IntroductionService::class)->sendBlocker($a, $c)?->reason);
    }

    public function test_buying_from_the_wallet_stacks_the_period_and_grants_paid_credits(): void
    {
        $user = $this->member();
        event(new Registered($user));
        $trialEnd = $this->svc()->endsAt($user->id);
        $this->deposit($user, $this->package()->price_rial + 5_000_000);

        $result = $this->svc()->buy($user, app(PaymentService::class));

        $purchase = $result['purchase'];
        $this->assertSame('completed', $purchase->status);
        $this->assertNull($result['redirect']);
        $this->assertSame(5_000_000, app(WalletLedger::class)->balance($user->id));
        $period = Membership::find($purchase->membership_id);
        $this->assertEquals($trialEnd, $period->starts_at, 'The package starts when the trial ends.');
        $this->assertEquals($trialEnd->addDays(90), $this->svc()->endsAt($user->id));
        $this->assertSame(13, app(CreditLedger::class)->available($user->id));
        $this->assertEquals($period->ends_at, CreditLot::find($purchase->credit_lot_id)->expires_at);

        // Completing again changes nothing.
        $this->assertTrue($this->svc()->complete($purchase));
        $this->assertSame(5_000_000, app(WalletLedger::class)->balance($user->id));
    }

    public function test_a_short_wallet_pays_the_difference_at_the_gateway_then_completes(): void
    {
        $user = $this->member();
        $this->deposit($user, 2_000_000);

        Livewire::actingAs($user)->test(MembershipPage::class)->call('buy')->assertRedirectContains('/_dev/bank/');

        $payment = PaymentTransaction::sole();
        $this->assertSame('purchase', $payment->purpose);
        $this->assertSame($this->package()->price_rial - 2_000_000, $payment->amount_rial);
        $this->assertSame('awaiting_payment', MembershipPurchase::sole()->status);

        $callback = FakeGateway::settle($payment->authority, paid: true);
        $this->get($callback)->assertRedirect(route('membership'))->assertSessionHas('status');

        $this->assertSame('completed', MembershipPurchase::sole()->status);
        $this->assertSame(0, app(WalletLedger::class)->balance($user->id));
        $this->assertTrue($this->svc()->isActive($user->id));
    }

    public function test_refund_of_an_unused_purchase(): void
    {
        $user = $this->member();
        $this->deposit($user, $this->package()->price_rial * 2);
        $first = $this->svc()->buy($user, app(PaymentService::class))['purchase'];
        $second = $this->svc()->buy($user, app(PaymentService::class))['purchase'];

        try {
            $this->svc()->refund($second, $this->staff('support_operator'), 'درخواست عضو');
            $this->fail('Support operator refunded.');
        } catch (AuthorizationException) {
        }

        // Spend one credit of the first purchase: it can no longer be refunded automatically.
        app(CreditLedger::class)->debit($user->id, 'spend:1', 'test', 1);
        $admin = $this->staff('administrator');
        $this->expectRefusal(fn () => $this->svc()->refund($first, $admin, 'درخواست عضو'), 'credits_used');

        $this->svc()->refund($second, $admin, 'درخواست عضو پیش از استفاده');
        $this->assertSame('refunded', $second->fresh()->status);
        $this->assertNotNull(Membership::find($second->membership_id)->revoked_at);
        $this->assertSame(0, CreditLot::find($second->credit_lot_id)->remaining);
        $this->assertSame($this->package()->price_rial, app(WalletLedger::class)->balance($user->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'membership.refunded']);
    }

    public function test_package_changes_create_versions(): void
    {
        $user = $this->member();
        $this->deposit($user, $this->package()->price_rial);
        $purchase = $this->svc()->buy($user, app(PaymentService::class))['purchase'];
        $oldPrice = $purchase->price_rial;

        $this->svc()->savePackage(['title' => 'بسته تازه', 'price_rial' => 15_000_000, 'credits' => 12, 'validity_days' => 120, 'credits_expire' => false, 'is_active' => true], $this->staff('administrator'));

        $this->assertSame(1, MembershipPackage::where('is_active', true)->count());
        $this->assertSame(15_000_000, MembershipPackage::current()->price_rial);
        $this->assertSame($oldPrice, $purchase->fresh()->package->price_rial);

        $this->expectException(AuthorizationException::class);
        $this->svc()->savePackage(['title' => 'x', 'price_rial' => 1, 'credits' => 1, 'validity_days' => 1, 'credits_expire' => true, 'is_active' => true], $this->staff('support_operator'));
    }

    public function test_member_and_admin_pages(): void
    {
        $user = $this->member();
        event(new Registered($user));
        $this->actingAs($user)->get('/membership')->assertOk()->assertSee('دوره آزمایشی')->assertSee($this->package()->title);
        $this->actingAs($this->staff('administrator'))->get('/admin/membership')->assertOk();
        $this->actingAs($this->staff('support_operator'))->get('/admin/membership')->assertForbidden();
        $this->actingAs($this->staff('support_operator'))->get('/admin/payments?tab=purchases')->assertOk();
    }

    private function expectRefusal(callable $fn, string $message): void
    {
        try {
            $fn();
            $this->fail("Expected [{$message}].");
        } catch (\InvalidArgumentException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }
}
