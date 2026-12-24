<?php

namespace Tests\Feature\Operations;

use App\Modules\Operations\Services\DoctorService;
use App\Modules\Operations\Services\HealthService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    private function upFresh()
    {
        Cache::forget('ops:up');   // /up caches its verdict for 15 seconds

        return $this->get('/up');
    }

    public function test_health_checks_pass_and_up_reports_ok(): void
    {
        $rows = collect(app(HealthService::class)->checks())->keyBy('check');

        foreach (['database', 'cache', 'storage', 'queue backlog', 'disk space'] as $check) {
            $this->assertSame('ok', $rows[$check]['status'], "{$check}: {$rows[$check]['detail']}");
        }
        $this->assertFalse($rows->has('scheduler'), 'Heartbeats are only checked when workers are expected.');
        $this->upFresh()->assertOk();
        $this->artisan('zaryab:health')->assertExitCode(0);
    }

    public function test_missing_or_stale_heartbeats_fail_until_scheduler_and_worker_run(): void
    {
        config(['zaryab.ops.expect_workers' => true]);
        Cache::forget(HealthService::SCHEDULER_KEY);
        Cache::forget(HealthService::QUEUE_KEY);

        $this->upFresh()->assertStatus(500);
        $this->artisan('zaryab:health')->assertExitCode(1);

        // The scheduled heartbeat records the scheduler and queues a job a worker must run (sync here).
        $this->artisan('zaryab:heartbeat')->assertExitCode(0);
        $this->upFresh()->assertOk();
        $this->artisan('zaryab:health --quiet-ok')->assertExitCode(0);

        $this->travel(5)->minutes();   // scheduler limit 180 s, queue limit 600 s
        $rows = collect(app(HealthService::class)->checks())->keyBy('check');
        $this->assertSame('fail', $rows['scheduler']['status']);
        $this->assertSame('ok', $rows['queue worker']['status']);
        $this->upFresh()->assertStatus(500);
    }

    public function test_queue_backlog_fails_when_jobs_wait_too_long(): void
    {
        config(['queue.default' => 'database']);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes(30)->getTimestamp(), 'created_at' => now()->subMinutes(30)->getTimestamp()]);

        $row = collect(app(HealthService::class)->checks())->firstWhere('check', 'queue backlog');
        $this->assertSame('fail', $row['status']);
        $this->assertStringContainsString('1 waiting', $row['detail']);
    }

    public function test_doctor_fails_on_development_settings(): void
    {
        $report = app(DoctorService::class)->report();
        $app = collect($report['Application'])->keyBy('check');

        $this->assertSame('fail', $app['APP_ENV']['status']);
        $this->assertSame('fail', collect($report['Providers'])->firstWhere('check', 'SMS driver')['status']);
        $this->assertGreaterThan(0, app(DoctorService::class)->failures($report));
        $this->artisan('zaryab:doctor')->assertExitCode(1);
    }

    public function test_doctor_accepts_a_production_configuration_and_never_prints_secrets(): void
    {
        $secret = 'kv-'.Str::random(24);
        app()->detectEnvironment(fn () => 'production');
        config([
            'app.debug' => false, 'app.url' => 'https://zaryab.ir', 'zaryab.hash_key' => Str::random(48),
            'session.secure' => true, 'session.encrypt' => true, 'session.driver' => 'database',
            'queue.default' => 'database', 'cache.default' => 'database', 'zaryab.ops.expect_workers' => true,
            'zaryab.sms.driver' => 'kavenegar', 'zaryab.sms.kavenegar.api_key' => $secret, 'zaryab.sms.kavenegar.sender' => '2000660110',
            'zaryab.identity.driver_a' => 'zohal', 'zaryab.identity.driver_b' => 'zohal', 'zaryab.identity.zohal.token' => $secret,
            'zaryab.payments.driver' => 'zarinpal', 'zaryab.payments.zarinpal.merchant_id' => $secret,
            'zaryab.payments.zarinpal.api_url' => 'https://payment.zarinpal.com/pg/v4/payment',
        ]);

        try {
            $report = app(DoctorService::class)->report();
        } finally {
            app()->detectEnvironment(fn () => 'testing');
        }

        foreach (['Application', 'Sessions and security', 'Providers'] as $section) {
            foreach ($report[$section] as $row) {
                $this->assertNotSame('fail', $row['status'], "{$section} / {$row['check']}: {$row['detail']}");
            }
        }
        $this->assertStringNotContainsString($secret, json_encode($report));

        config(['zaryab.payments.zarinpal.api_url' => 'https://sandbox.zarinpal.com/pg/v4/payment']);
        app()->detectEnvironment(fn () => 'production');
        try {
            $payment = collect(app(DoctorService::class)->report()['Providers'])->firstWhere('check', 'Payment driver');
        } finally {
            app()->detectEnvironment(fn () => 'testing');
        }
        $this->assertSame('fail', $payment['status']);
        $this->assertStringContainsString('sandbox', $payment['detail']);
    }

    public function test_prune_removes_expired_data_and_keeps_recent_rows_and_ledgers(): void
    {
        $member = $this->member();
        $other = $this->member();
        $old = now()->subDays(400);

        DB::table('otp_codes')->insert([
            ['mobile' => '09120000001', 'purpose' => 'register', 'code_hash' => str_repeat('a', 64), 'expires_at' => $old, 'created_at' => $old],
            ['mobile' => '09120000002', 'purpose' => 'register', 'code_hash' => str_repeat('b', 64), 'expires_at' => now(), 'created_at' => now()],
        ]);
        foreach ([$old, now()] as $i => $at) {
            DB::table('sms_messages')->insert(['recipient_hash' => str_repeat((string) $i, 64), 'recipient_masked' => '0912***0001', 'template' => 'intro_received', 'driver' => 'fake', 'status' => 'sent', 'created_at' => $at, 'updated_at' => $at]);
        }
        foreach ([['read' => $old], ['read' => now()], ['read' => null]] as $n) {
            DB::table('notifications')->insert(['id' => (string) Str::uuid(), 'type' => 'App\\Notice', 'notifiable_type' => 'App\\Models\\User', 'notifiable_id' => $member->id, 'data' => '{}', 'read_at' => $n['read'], 'created_at' => $old, 'updated_at' => $old]);
        }
        DB::table('compatibility_results')->insert(['user_id' => $member->id, 'candidate_id' => $other->id, 'score' => 50, 'mandatory_ok' => true, 'factors' => '[]', 'signature' => str_repeat('c', 40), 'computed_at' => $old]);
        DB::table('compatibility_results')->insert(['user_id' => $other->id, 'candidate_id' => $member->id, 'score' => 50, 'mandatory_ok' => true, 'factors' => '[]', 'signature' => str_repeat('d', 40), 'computed_at' => now()]);
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => $old]);
        $audit = DB::table('audit_logs')->count();

        $this->artisan('zaryab:prune')->assertExitCode(0);

        $this->assertSame(['09120000002'], DB::table('otp_codes')->pluck('mobile')->all());
        $this->assertSame(1, DB::table('sms_messages')->count());
        $this->assertSame(2, DB::table('notifications')->where('notifiable_id', $member->id)->count(), 'Recent and unread notifications stay.');
        $this->assertSame([$other->id], DB::table('compatibility_results')->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame($audit, DB::table('audit_logs')->count(), 'Audit logs are never pruned.');
    }

    public function test_perf_seed_builds_browsable_members_and_refuses_production(): void
    {
        $before = DB::table('users')->count();
        $this->artisan('zaryab:perf-seed', ['--members' => 20, '--introductions' => 10, '--audit' => 50])->assertExitCode(0);

        $this->assertSame($before + 20, DB::table('users')->count());
        $this->assertSame(20, DB::table('member_profiles')->whereNotNull('completed_at')->where('user_id', '>', $before)->count());
        $this->assertGreaterThan(0, DB::table('introduction_requests')->count());

        app()->detectEnvironment(fn () => 'production');
        try {
            $this->artisan('zaryab:perf-seed', ['--members' => 10])->assertExitCode(1);
            $this->artisan('zaryab:benchmark')->assertExitCode(1);
        } finally {
            app()->detectEnvironment(fn () => 'testing');
        }
        $this->assertSame($before + 20, DB::table('users')->count());
    }

    public function test_retention_settings_are_admin_editable(): void
    {
        $definitions = config('zaryab-settings.definitions');
        foreach (['retention.otp_days', 'retention.sms_days', 'retention.notifications_days', 'retention.compatibility_days', 'retention.failed_jobs_days'] as $key) {
            $this->assertSame('retention', $definitions[$key]['group']);
            $this->assertIsInt(setting($key));
        }
    }
}
