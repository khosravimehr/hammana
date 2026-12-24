<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Models\User;
use App\Modules\Admin\Services\AdminStatsService;
use App\Support\Audit\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Administrator dashboard (spec §18): KPIs need stats.view; queues follow each permission. */
class DashboardController
{
    public function __invoke(Request $request, AdminStatsService $stats): View
    {
        $user = $request->user();
        $days = (int) $request->query('days', 30);
        $days = array_key_exists($days, AdminStatsService::PERIODS) ? $days : 30;
        $stats->forPeriod($days);
        $canStats = $user->can('stats.view');

        return view('admin.dashboard', [
            'days' => $days,
            'periods' => AdminStatsService::PERIODS,
            'canStats' => $canStats,
            'members' => $canStats ? $stats->members() : null,
            'daily' => $canStats ? $stats->dailyRegistrations() : [],
            'intros' => $canStats ? $stats->introductions() : null,
            'payments' => $canStats ? $stats->payments() : null,
            'wallets' => $canStats ? $stats->wallets() : null,
            'referrals' => $canStats ? $stats->referrals() : null,
            'counseling' => $canStats ? $stats->counseling() : null,
            'queues' => $stats->queues(),
            'recentMembers' => $user->can('members.view')
                // Newest member ids straight from the role index (the role scope + latest() sorted every member).
                ? User::whereIn('id', DB::table('model_has_roles')->where(['role_id' => AdminStatsService::memberRoleId(), 'model_type' => User::class])
                    ->orderByDesc('model_id')->limit(6)->pluck('model_id'))->orderByDesc('id')->get()
                : collect(),
            'recentEvents' => $user->can('audit.view')
                ? AuditLog::with('actor')->latest('id')->limit(8)->get()
                : collect(),
        ]);
    }
}
