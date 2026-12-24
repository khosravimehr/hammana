<?php

namespace Tests\Feature\Admin;

use App\Modules\Admin\Services\AdminStatsService;
use App\Modules\Introductions\Services\IntroductionService;
use App\Modules\Membership\Enums\LotKind;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Wallet\Enums\WalletTxType;
use App\Modules\Wallet\Services\WalletLedger;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardStatsTest extends TestCase
{
    private function ready(string $gender)
    {
        $user = $this->completeMember([], $gender);
        $this->verifyIdentity($user);
        app(MembershipService::class)->extend($user->id, 60, 'admin', 'test', $user->id);
        app(CreditLedger::class)->grant($user->id, LotKind::Paid, 5, null, 'c:'.$user->id);

        return $user;
    }

    public function test_figures_come_from_the_database(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');
        $c = $this->ready('male');
        $intros = app(IntroductionService::class);
        $intros->accept($intros->send($b, $a)['request'], $a);
        $intros->reject($intros->send($c, $a)['request'], $a);
        app(WalletLedger::class)->credit($a->id, 2_000_000, WalletTxType::Deposit, 'dep:a');
        DB::table('payment_transactions')->insert([
            ['uuid' => 'p1', 'user_id' => $a->id, 'purpose' => 'deposit', 'amount_rial' => 2_000_000, 'gateway' => 'fake', 'status' => 'paid', 'created_at' => now(), 'updated_at' => now()],
            ['uuid' => 'p2', 'user_id' => $a->id, 'purpose' => 'deposit', 'amount_rial' => 500_000, 'gateway' => 'fake', 'status' => 'failed', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $stats = app(AdminStatsService::class)->forPeriod(30);

        $this->assertSame(3, $stats->members()['total']);
        $this->assertSame(3, $stats->members()['verified']);
        $this->assertSame(3, $stats->members()['active_memberships']);
        $i = $stats->introductions();
        $this->assertSame([2, 1, 1, 50.0, 50.0], [$i['sent'], $i['accepted'], $i['rejected'], $i['acceptance_rate'], $i['rejection_rate']]);
        $p = $stats->payments();
        $this->assertSame([1, 2_000_000, 1, 50.0], [$p['paid_count'], $p['paid_rial'], $p['failed_count'], $p['success_rate']]);
        $this->assertSame(2_000_000, $stats->wallets()['total_balance']);
    }

    public function test_kpis_need_stats_permission_but_queues_follow_each_permission(): void
    {
        $this->actingAs($this->staff('administrator'))->get('/admin?days=7')->assertOk()->assertSee('نرخ پذیرش')->assertSee('کیف پول‌ها');
        $this->actingAs($this->staff('moderator'))->get('/admin')->assertOk()
            ->assertDontSee('نرخ پذیرش')->assertSee('گزارش‌های تخلف باز')->assertSee('عکس‌های در انتظار بررسی');
    }
}
