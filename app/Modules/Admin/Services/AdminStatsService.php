<?php

namespace App\Modules\Admin\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Administrator dashboard figures (spec §18). Every number is a query on the live
 * tables; nothing is estimated or cached. Raw query builder is used so enum casts
 * never interfere with grouping.
 */
class AdminStatsService
{
    public const PERIODS = [7 => '۷ روز', 30 => '۳۰ روز', 90 => '۹۰ روز'];

    private CarbonImmutable $from;

    public function __construct()
    {
        $this->from = CarbonImmutable::now()->subDays(30)->startOfDay();
    }

    public function forPeriod(int $days): static
    {
        $days = array_key_exists($days, self::PERIODS) ? $days : 30;
        $this->from = CarbonImmutable::now()->subDays($days - 1)->startOfDay();

        return $this;
    }

    public function from(): CarbonImmutable
    {
        return $this->from;
    }

    /** @return array<string, int> */
    public function members(): array
    {
        // One pass over the members instead of one count per status (docs/PERFORMANCE.md).
        $counts = $this->members_query()->selectRaw(
            "COUNT(*) as total, SUM(CASE WHEN u.status = 'active' THEN 1 ELSE 0 END) as active, ".
            "SUM(CASE WHEN u.status = 'suspended' THEN 1 ELSE 0 END) as suspended, ".
            "SUM(CASE WHEN u.status = 'deactivated' THEN 1 ELSE 0 END) as deactivated, ".
            'SUM(CASE WHEN u.created_at >= ? THEN 1 ELSE 0 END) as fresh', [$this->from]
        )->first();

        return [
            'total' => (int) $counts->total,
            'active' => (int) $counts->active,
            'suspended' => (int) $counts->suspended,
            'deactivated' => (int) $counts->deactivated,
            'pending_deletion' => DB::table('users')->where('status', 'deactivated')->whereNotNull('deletion_due_at')->count(),
            'new' => (int) $counts->fresh,
            'profiles_complete' => DB::table('member_profiles')->whereNotNull('completed_at')->count(),
            // Members with both services verified, counted in the database (covering index on status, user_id, service).
            'verified' => DB::query()->fromSub(DB::table('identity_verifications')->where('status', 'verified')
                ->select('user_id')->groupBy('user_id')->havingRaw('COUNT(DISTINCT service) = 2'), 'v')->count(),
            'active_memberships' => DB::table('memberships')->whereNull('revoked_at')
                ->where('starts_at', '<=', now())->where('ends_at', '>', now())->distinct()->count('user_id'),
        ];
    }

    /** Registrations per day in the period (zero-filled). @return list<array{date: CarbonImmutable, total: int}> */
    public function dailyRegistrations(): array
    {
        $counts = $this->members_query()->where('u.created_at', '>=', $this->from)
            ->selectRaw('DATE(u.created_at) as day, COUNT(*) as total')->groupBy('day')->pluck('total', 'day');

        $days = (int) $this->from->diffInDays(CarbonImmutable::now()->startOfDay()) + 1;

        return collect(range(0, $days - 1))->map(function ($i) use ($counts) {
            $day = $this->from->addDays($i);

            return ['date' => $day, 'total' => (int) ($counts[$day->toDateString()] ?? 0)];
        })->all();
    }

    /**
     * Requests sent in the period and how the decided ones ended.
     *
     * @return array<string, int|float|null>
     */
    public function introductions(): array
    {
        $byStatus = DB::table('introduction_requests')->where('created_at', '>=', $this->from)
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $count = fn (string ...$s) => (int) collect($s)->sum(fn ($x) => $byStatus[$x] ?? 0);

        // "Accepted" includes introductions that later ended (withdrawn / closed after acceptance).
        $accepted = DB::table('introduction_requests as ir')->where('ir.created_at', '>=', $this->from)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('introduction_state_histories as h')
                ->whereColumn('h.introduction_request_id', 'ir.id')->where('h.to_status', 'accepted'))
            ->count();
        $rejected = $count('rejected');
        $expired = $count('expired');
        $decided = $accepted + $rejected + $expired;

        return [
            'sent' => (int) $byStatus->sum(),
            'pending' => DB::table('introduction_requests')->where('status', 'pending')->count(),
            'accepted' => $accepted,
            'rejected' => $rejected,
            'expired' => $expired,
            'cancelled' => $count('cancelled'),
            'acceptance_rate' => $decided ? round($accepted / $decided * 100, 1) : null,
            'rejection_rate' => $decided ? round($rejected / $decided * 100, 1) : null,
            'active_now' => DB::table('introduction_requests')->where('status', 'accepted')->count(),
        ];
    }

    /** @return array<string, int|float|null> */
    public function payments(): array
    {
        $q = DB::table('payment_transactions')->where('created_at', '>=', $this->from);
        $paid = (clone $q)->where('status', 'paid');
        $finished = (clone $q)->whereIn('status', ['paid', 'failed', 'cancelled', 'expired'])->count();

        return [
            'paid_count' => (clone $paid)->count(),
            'paid_rial' => (int) (clone $paid)->sum('amount_rial'),
            'failed_count' => (clone $q)->whereIn('status', ['failed', 'cancelled', 'expired'])->count(),
            'success_rate' => $finished ? round((clone $paid)->count() / $finished * 100, 1) : null,
            'purchases' => DB::table('membership_purchases')->where('status', 'completed')->where('completed_at', '>=', $this->from)->count(),
            'purchase_rial' => (int) DB::table('membership_purchases')->where('status', 'completed')->where('completed_at', '>=', $this->from)->sum('price_rial'),
            'refunds' => DB::table('membership_purchases')->where('status', 'refunded')->where('refunded_at', '>=', $this->from)->count(),
        ];
    }

    /** @return array<string, int> */
    public function wallets(): array
    {
        $tx = DB::table('wallet_transactions')->where('created_at', '>=', $this->from);

        return [
            'total_balance' => (int) DB::table('wallets')->sum('balance'),
            'funded_wallets' => DB::table('wallets')->where('balance', '>', 0)->count(),
            'deposits' => (int) (clone $tx)->where('type', 'deposit')->sum('amount'),
            'spent' => (int) -(clone $tx)->where('type', 'purchase')->sum('amount'),
            'withdrawals' => (int) -(clone $tx)->where('type', 'withdrawal')->sum('amount'),
        ];
    }

    /** @return array<string, int> */
    public function referrals(): array
    {
        return [
            'invited' => DB::table('referrals')->where('created_at', '>=', $this->from)->count(),
            'registered' => DB::table('referrals')->whereNotNull('registered_at')->where('registered_at', '>=', $this->from)->count(),
            'qualified' => DB::table('referrals')->whereNotNull('qualified_at')->where('qualified_at', '>=', $this->from)->count(),
            'rewards' => DB::table('referral_rewards')->where('created_at', '>=', $this->from)->count(),
            'rejected' => DB::table('referrals')->where('status', 'rejected')->where('updated_at', '>=', $this->from)->count(),
        ];
    }

    /** @return array<string, int> */
    public function counseling(): array
    {
        return [
            'requested' => DB::table('counseling_cases')->where('created_at', '>=', $this->from)->count(),
            'open' => DB::table('counseling_cases')->whereIn('status', ['requested', 'accepted', 'in_progress'])->count(),
            'awaiting_consent' => DB::table('counseling_cases')->where('status', 'awaiting_consent')->count(),
            'completed' => DB::table('counseling_cases')->where('status', 'completed')->where('updated_at', '>=', $this->from)->count(),
            'centers' => DB::table('counseling_centers')->where('status', 'approved')->count(),
            'appointments' => DB::table('counseling_appointments')->where('created_at', '>=', $this->from)->count(),
        ];
    }

    /** Work queues for moderators and support. @return array<string, int> */
    public function queues(): array
    {
        return [
            'open_reports' => DB::table('reports')->where('status', 'open')->count(),
            'pending_photos' => DB::table('profile_photos')->where('status', 'pending')->count(),
            'identity_errors' => DB::table('identity_verifications')->where('status', 'error')->count(),
            'counseling_reviews' => DB::table('counseling_centers')->whereIn('status', ['submitted', 'under_review'])->count()
                + DB::table('counselors')->whereIn('status', ['submitted', 'under_review'])->count(),
            'active_restrictions' => DB::table('member_restrictions')->whereNull('lifted_at')
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->count(),
        ];
    }

    private function members_query(): Builder
    {
        return DB::table('users as u')->join('model_has_roles as mhr', fn ($j) => $j->on('mhr.model_id', '=', 'u.id')
            ->where('mhr.model_type', User::class)->where('mhr.role_id', self::memberRoleId()));
    }

    public static function memberRoleId(): int
    {
        return (int) DB::table('roles')->where(['name' => 'member', 'guard_name' => 'web'])->value('id');
    }
}
