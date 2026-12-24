<?php

namespace App\Modules\Operations\Services;

use App\Models\User;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Production readiness review (`php artisan zaryab:doctor`). Each row is ok, warn or fail;
 * deploy.sh stops when anything fails. Rows name settings, never their values.
 */
class DoctorService
{
    /** Append-only tables protected by MySQL triggers (one UPDATE and one DELETE trigger each). */
    public const IMMUTABLE_TABLES = [
        'audit_logs', 'credit_transactions', 'introduction_state_histories', 'wallet_transactions',
        'referral_rewards', 'family_permission_events', 'counseling_notes',
    ];

    /** Identity attempts may be deleted with their account but never edited. */
    public const EXTRA_TRIGGERS = ['identity_attempts_no_update'];

    public function __construct(private readonly HealthService $health) {}

    /** @return array<string, list<array{check: string, status: 'ok'|'warn'|'fail', detail: string}>> */
    public function report(): array
    {
        return [
            'Application' => $this->application(),
            'Sessions and security' => $this->security(),
            'Providers' => $this->providers(),
            'Database' => $this->database(),
            'PHP' => $this->php(),
            'Data' => $this->data(),
            'Runtime health' => $this->health->checks(),
        ];
    }

    public function failures(array $report): int
    {
        return collect($report)->flatten(1)->where('status', 'fail')->count();
    }

    private function application(): array
    {
        $url = (string) config('app.url');
        $hashKey = (string) config('zaryab.hash_key');

        return [
            $this->expect('APP_ENV', app()->environment('production'), 'production', 'is '.app()->environment()),
            $this->expect('APP_DEBUG', ! config('app.debug'), 'off', 'is on: error pages would show internals'),
            $this->expect('APP_KEY', filled(config('app.key')), 'set', 'missing: php artisan key:generate'),
            $this->expect('APP_URL', str_starts_with($url, 'https://') && ! Str::contains($url, ['localhost', '127.0.0.1', 'example']), 'https', 'must be the public https:// address'),
            $this->expect('ZARYAB_HASH_KEY', strlen($hashKey) >= 32 && $hashKey !== (string) config('app.key'), 'set', 'missing or shorter than 32 characters (it falls back to APP_KEY)'),
            $this->expect('APP_TIMEZONE', config('app.timezone') === 'Asia/Tehran', 'Asia/Tehran', 'is '.config('app.timezone')),
            $this->expect('LOG_LEVEL', ! in_array(config('logging.channels.daily.level', config('logging.channels.single.level')), ['debug'], true), 'not debug', 'debug logging writes too much detail', warnOnly: true),
            $this->cached('config', app()->configurationIsCached()),
            $this->cached('routes', app()->routesAreCached()),
            $this->cached('events', app()->eventsAreCached()),
        ];
    }

    private function security(): array
    {
        return [
            $this->expect('SESSION_SECURE_COOKIE', (bool) config('session.secure'), 'on', 'cookies would travel over plain http'),
            $this->expect('SESSION_ENCRYPT', (bool) config('session.encrypt'), 'on', 'session payloads are stored readable'),
            $this->expect('SESSION_DRIVER', in_array(config('session.driver'), ['database', 'redis'], true), (string) config('session.driver'), 'use database (sessions can then be ended per user)'),
            $this->expect('SESSION_SAME_SITE', in_array(config('session.same_site'), ['lax', 'strict'], true), (string) config('session.same_site'), 'must be lax or strict'),
            $this->expect('QUEUE_CONNECTION', ! in_array(config('queue.default'), ['sync', 'null'], true), (string) config('queue.default'), 'sync runs SMS and identity calls inside web requests'),
            $this->expect('CACHE_STORE', ! in_array(config('cache.default'), ['array', 'null'], true), (string) config('cache.default'), 'array loses rate limits between requests'),
            $this->expect('Workers expected', $this->health->expectWorkers(), 'yes', 'ZARYAB_EXPECT_WORKERS is off, so missing heartbeats are not reported', warnOnly: true),
        ];
    }

    private function providers(): array
    {
        $rows = [];
        $sms = (string) config('zaryab.sms.driver');
        $rows[] = $this->expect('SMS driver', $sms === 'kavenegar' && filled(config('zaryab.sms.kavenegar.api_key')) && filled(config('zaryab.sms.kavenegar.sender')),
            $sms, $sms === 'kavenegar' ? 'API key or sender missing' : 'must be kavenegar');

        $identityOk = true;
        foreach (['driver_a', 'driver_b'] as $key) {
            $identityOk = $identityOk && config("zaryab.identity.{$key}") === 'zohal';
        }
        $rows[] = setting('identity.direct_lookup')
            ? $this->expect('Identity drivers', $identityOk && filled(config('zaryab.identity.zohal.token')),
                config('zaryab.identity.driver_a').' / '.config('zaryab.identity.driver_b'), $identityOk ? 'Zohal token missing' : 'must be zohal')
            : ['check' => 'Identity drivers', 'status' => 'ok', 'detail' => 'Manual review enabled for both checks'];

        $pay = (string) config('zaryab.payments.driver');
        $sandbox = Str::contains((string) config('zaryab.payments.zarinpal.api_url'), 'sandbox');
        $rows[] = $this->expect('Payment driver', $pay === 'zarinpal' && filled(config('zaryab.payments.zarinpal.merchant_id')) && ! $sandbox,
            $pay, match (true) {
                $pay !== 'zarinpal' => 'must be zarinpal',
                $sandbox => 'points at the Zarinpal sandbox',
                default => 'merchant ID missing',
            });

        $google = (bool) config('zaryab.google.enabled');
        $rows[] = ['check' => 'Google sign-in', 'status' => 'ok', 'detail' => $google ? 'enabled' : 'disabled (optional)'];

        return $rows;
    }

    private function database(): array
    {
        try {
            $driver = DB::connection()->getDriverName();
        } catch (Throwable) {
            return [['check' => 'Connection', 'status' => 'fail', 'detail' => 'unreachable']];
        }
        $rows = [];

        $migrator = app('migrator');
        $pending = $this->pendingMigrations($migrator);
        $rows[] = $this->expect('Migrations', $pending === 0, 'up to date', "{$pending} pending: php artisan migrate --force");

        if ($driver !== 'mysql') {
            $rows[] = ['check' => 'Engine', 'status' => 'fail', 'detail' => "{$driver}: production runs on MySQL 8"];

            return $rows;
        }

        $version = (string) DB::selectOne('select version() as v')->v;
        $rows[] = $this->expect('MySQL version', version_compare($version, '8.0', '>='), $version, 'MySQL 8.0 or newer is required');

        $charset = DB::selectOne('select @@character_set_database as c, @@collation_database as k');
        $rows[] = $this->expect('Character set', $charset->c === 'utf8mb4', $charset->c.' / '.$charset->k, 'must be utf8mb4 for Persian text');

        $expected = collect(self::IMMUTABLE_TABLES)->flatMap(fn ($t) => ["{$t}_no_update", "{$t}_no_delete"])->merge(self::EXTRA_TRIGGERS)->all();
        $present = collect(DB::select('select trigger_name as n from information_schema.triggers where trigger_schema = database()'))->pluck('n')->all();
        $missing = array_values(array_diff($expected, $present));
        $rows[] = $this->expect('Append-only triggers', $missing === [], count($expected).' present', 'missing: '.implode(', ', $missing));

        $bind = DB::selectOne('select @@bind_address as b')?->b ?? null;
        if ($bind !== null) {
            $local = in_array($bind, ['127.0.0.1', '::1', 'localhost'], true);
            $rows[] = $this->expect('MySQL bind address', $local, $bind, "{$bind}: MySQL must listen on 127.0.0.1 only", warnOnly: ! in_array($bind, ['0.0.0.0', '*', '::'], true));
        }

        return $rows;
    }

    private function php(): array
    {
        $rows = [$this->expect('PHP version', version_compare(PHP_VERSION, '8.3.0', '>='), PHP_VERSION, 'PHP 8.3 or newer is required')];

        $missing = array_values(array_filter(['pdo_mysql', 'mbstring', 'intl', 'gd', 'bcmath', 'openssl', 'fileinfo', 'curl'], fn ($e) => ! extension_loaded($e)));
        $rows[] = $this->expect('Extensions', $missing === [], 'all loaded', 'missing: '.implode(', ', $missing));

        $opcache = function_exists('opcache_get_status') && (bool) ini_get('opcache.enable');
        $rows[] = $this->expect('OPcache', $opcache || PHP_SAPI === 'cli', $opcache ? 'on' : 'not checked from the CLI', 'off: enable it in php-fpm', warnOnly: true);

        $rows[] = $this->expect('expose_php', ! filter_var(ini_get('expose_php'), FILTER_VALIDATE_BOOL), 'off', 'on: the PHP version is sent in headers', warnOnly: true);
        $rows[] = $this->expect('zend.exception_ignore_args', filter_var(ini_get('zend.exception_ignore_args'), FILTER_VALIDATE_BOOL), 'on', 'off: stack traces could contain argument values');

        $upload = $this->bytes((string) ini_get('upload_max_filesize'));
        $needed = (int) setting('photos.max_upload_kb') * 1024;
        $rows[] = $this->expect('upload_max_filesize', $upload >= $needed, ini_get('upload_max_filesize'), 'smaller than the photo size limit ('.(int) setting('photos.max_upload_kb').' KB)');

        return $rows;
    }

    private function data(): array
    {
        try {
            $superAdmins = User::role('super_admin')->where('status', 'active')->count();
            $legal = DB::table('legal_documents')->whereNotNull('published_at')->distinct()->count('type');
            $packages = DB::table('membership_packages')->where('is_active', true)->count();
            $basic = DB::table('questionnaires')->where(['key' => 'basic', 'is_active' => true])->whereNotNull('current_version_id')->exists();
            $domains = DB::table('questionnaires')->whereNotNull('questionnaire_domain_id')->whereNotNull('current_version_id')->count();
        } catch (Throwable) {
            return [['check' => 'Seed data', 'status' => 'fail', 'detail' => 'tables missing: run the migrations and seeders']];
        }

        return [
            $this->expect('Super admin', $superAdmins > 0, (string) $superAdmins, 'none: php artisan zaryab:create-staff --role=super_admin'),
            $this->expect('Terms and privacy published', $legal >= 2, "{$legal} of 2", 'publish both in /admin/legal'),
            $this->expect('Active membership package', $packages > 0, (string) $packages, 'none active: members cannot buy a membership (/admin/membership)', warnOnly: true),
            $this->expect('Basic questionnaire published', $basic, $basic ? 'yes' : 'no', 'run: php artisan questionnaires:install-bank'),
            $this->expect('Compatibility domain questionnaires', $domains >= 18, "{$domains} of 18", 'run: php artisan questionnaires:install-bank', warnOnly: true),
        ];
    }

    private function pendingMigrations(Migrator $migrator): int
    {
        if (! $migrator->repositoryExists()) {
            return PHP_INT_MAX;
        }
        $files = $migrator->getMigrationFiles([database_path('migrations')]);

        return count(array_diff(array_keys($files), $migrator->getRepository()->getRan()));
    }

    private function cached(string $what, bool $cached): array
    {
        return $this->expect(ucfirst($what).' cache', $cached, 'cached', 'not cached: php artisan optimize', warnOnly: true);
    }

    private function expect(string $check, bool $ok, string $okDetail, string $failDetail, bool $warnOnly = false): array
    {
        return ['check' => $check, 'status' => $ok ? 'ok' : ($warnOnly ? 'warn' : 'fail'), 'detail' => $ok ? $okDetail : $failDetail];
    }

    private function bytes(string $value): int
    {
        $value = trim($value);
        $unit = strtolower(substr($value, -1));
        $number = (int) $value;

        return match ($unit) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
