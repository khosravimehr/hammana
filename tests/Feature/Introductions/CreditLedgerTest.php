<?php

namespace Tests\Feature\Introductions;

use App\Modules\Membership\Enums\LotKind;
use App\Modules\Membership\Exceptions\InsufficientCredits;
use App\Modules\Membership\Models\CreditLot;
use App\Modules\Membership\Models\CreditTransaction;
use App\Modules\Membership\Services\CreditLedger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class CreditLedgerTest extends TestCase
{
    private function ledger(): CreditLedger
    {
        return app(CreditLedger::class);
    }

    public function test_grants_are_idempotent_per_key(): void
    {
        $user = $this->member();

        $first = $this->ledger()->grant($user->id, LotKind::Paid, 5, null, 'pkg:1');
        $again = $this->ledger()->grant($user->id, LotKind::Paid, 5, null, 'pkg:1');

        $this->assertTrue($first->is($again));
        $this->assertSame(5, $this->ledger()->available($user->id));
        $this->assertSame(5, $this->ledger()->account($user->id)->balance);
        $this->assertSame(5, $first->balance_after);
    }

    public function test_debits_use_the_soonest_expiring_lot_and_never_go_negative(): void
    {
        $user = $this->member();
        $this->ledger()->grant($user->id, LotKind::Paid, 1, null, 'paid');
        $this->ledger()->grant($user->id, LotKind::Trial, 1, now()->addDays(3), 'trial');

        $first = $this->ledger()->debit($user->id, 'd1', 'test', 1);
        $this->assertSame(LotKind::Trial, $first->lot->kind);
        $this->assertSame(1, $first->balance_after);

        $this->assertTrue($first->is($this->ledger()->debit($user->id, 'd1', 'test', 1)), 'Same key must not debit twice.');
        $this->ledger()->debit($user->id, 'd2', 'test', 2);

        $this->expectException(InsufficientCredits::class);
        $this->ledger()->debit($user->id, 'd3', 'test', 3);
    }

    public function test_refunds_return_once_and_survive_lot_expiry(): void
    {
        $user = $this->member();
        $this->ledger()->grant($user->id, LotKind::Trial, 1, now()->addDay(), 'trial');
        $debit = $this->ledger()->debit($user->id, 'd1', 'test', 1);

        $this->travel(2)->days();   // the original lot has expired
        $refund = $this->ledger()->refund($debit, 'r1');
        $this->ledger()->refund($debit, 'r1');

        $this->assertSame(1, CreditTransaction::where('type', 'refund')->count());
        $this->assertSame(LotKind::Refund, $refund->lot->kind);
        $this->assertSame(1, $this->ledger()->available($user->id));
    }

    public function test_expired_lots_are_written_off_in_the_ledger(): void
    {
        $user = $this->member();
        $this->ledger()->grant($user->id, LotKind::Trial, 3, now()->addDay(), 'trial');

        $this->travel(2)->days();
        $this->assertSame(0, $this->ledger()->available($user->id));
        $this->artisan('credits:expire')->assertSuccessful();
        $this->artisan('credits:expire')->assertSuccessful();

        $expire = CreditTransaction::where('type', 'expire')->sole();
        $this->assertSame(-3, $expire->amount);
        $this->assertSame(0, CreditLot::first()->remaining);
        $this->assertSame(0, $this->ledger()->account($user->id)->balance);
    }

    public function test_ledger_rows_are_immutable(): void
    {
        $tx = $this->ledger()->grant($this->member()->id, LotKind::Admin, 1, null, 'g');

        try {
            $tx->update(['amount' => 100]);
            $this->fail('Ledger row was updated.');
        } catch (LogicException) {
            $this->assertSame(1, $tx->fresh()->amount);
        }

        if (DB::getDriverName() === 'mysql') {
            $this->expectException(QueryException::class);
            DB::table('credit_transactions')->where('id', $tx->id)->update(['amount' => 100]);
        }
    }

    public function test_admin_adjustments_need_permission_and_are_audited(): void
    {
        $member = $this->member();

        try {
            $this->ledger()->adminGrant($member, 2, null, 'جبران مشکل فنی', $this->staff('support_operator'));
            $this->fail('Support operator adjusted credits.');
        } catch (AuthorizationException) {
        }

        $admin = $this->staff('administrator');
        $this->ledger()->adminGrant($member, 2, null, 'جبران مشکل فنی', $admin);
        $this->ledger()->adminDeduct($member, 1, 'ثبت اشتباه', $admin);

        $this->assertSame(1, $this->ledger()->available($member->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'credits.granted', 'subject_id' => $member->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'credits.deducted', 'subject_id' => $member->id]);

        $this->expectException(InsufficientCredits::class);
        $this->ledger()->adminDeduct($member, 5, 'بیش از موجودی', $admin);
    }

    public function test_new_members_receive_trial_credits_once(): void
    {
        $user = $this->member();
        event(new Registered($user));
        event(new Registered($user));

        $this->assertSame(3, $this->ledger()->available($user->id));
        $lot = CreditLot::sole();
        $this->assertSame(LotKind::Trial, $lot->kind);
        $this->assertTrue($lot->expires_at->between(now()->addDays(29), now()->addDays(31)));

        // Staff accounts get none.
        $staff = $this->staff('moderator');
        event(new Registered($staff));
        $this->assertSame(0, $this->ledger()->available($staff->id));
    }
}
