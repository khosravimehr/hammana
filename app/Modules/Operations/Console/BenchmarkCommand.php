<?php

namespace App\Modules\Operations\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Page-level benchmark for the performance review (docs/PERFORMANCE.md): renders real pages
 * through the HTTP kernel in-process and reports time and query counts. Local only.
 */
class BenchmarkCommand extends Command
{
    protected $signature = 'zaryab:benchmark
        {--viewer= : Member mobile to browse as (default: the first synthetic member)}
        {--admin=09120000001 : Staff mobile for admin pages}
        {--runs=5 : Measured runs per page (after one warm-up)}
        {--only= : Only pages whose name contains this text}
        {--slow=0 : Also print the N slowest queries of each page}';

    protected $description = 'Time member and admin pages with query counts on the current database (local only)';

    public function handle(Kernel $kernel): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('zaryab:benchmark only runs in the local or testing environment.');

            return self::FAILURE;
        }

        $viewer = $this->option('viewer')
            ? User::where('mobile', $this->option('viewer'))->first()
            : User::where('mobile', 'like', '0917%')->where('last_name', 'like', 'آزمایشی %')->where('status', 'active')->orderBy('id')->first();
        $admin = User::where('mobile', $this->option('admin'))->first();
        if (! $viewer || ! $admin) {
            $this->error('Viewer or admin not found (run zaryab:perf-seed first, or pass --viewer).');

            return self::FAILURE;
        }

        $runs = max(1, (int) $this->option('runs'));
        $members = DB::table('users')->count();
        // A member the viewer may see: the best match from the discover run that precedes it.
        $candidate = fn () => '/members/'.DB::table('compatibility_results as c')->join('member_profiles as mp', 'mp.user_id', '=', 'c.candidate_id')
            ->where('c.user_id', $viewer->id)->where('c.mandatory_ok', true)->orderByDesc('c.score')->value('mp.public_id');
        $forgetCompat = fn () => DB::table('compatibility_results')->where('user_id', $viewer->id)->delete();

        $this->info("Database: {$members} users. Viewer {$viewer->id}, admin {$admin->id}, {$runs} runs per page.");

        $scenarios = [
            ['Member dashboard', $viewer, '/dashboard', null],
            ['Discover (cold: no cached compatibility)', $viewer, '/discover', $forgetCompat],
            ['Discover (warm)', $viewer, '/discover', null],
            ['Discover, newest, filtered', $viewer, '/discover?sort=newest&age_min=25&age_max=35', null],
            ['Member profile page', $viewer, $candidate, null],
            ['Requests', $viewer, '/requests', null],
            ['Messages', $viewer, '/messages', null],
            ['Credits', $viewer, '/credits', null],
            ['Admin dashboard (30 days)', $admin, '/admin', null],
            ['Admin dashboard (90 days)', $admin, '/admin?days=90', null],
            ['Admin members list', $admin, '/admin/users', null],
            ['Admin members search', $admin, '/admin/users?q=09121111111', null],
            ['Admin member page', $admin, '/admin/users/'.$viewer->id, null],
            ['Admin audit log', $admin, '/admin/audit', null],
            ['Admin introductions', $admin, '/admin/introductions', null],
        ];

        $rows = [];
        foreach ($scenarios as [$label, $user, $uri, $before]) {
            if ($this->option('only') && ! str_contains(strtolower($label), strtolower($this->option('only')))) {
                continue;
            }
            $times = [];
            $queries = 0;
            $status = 0;
            for ($i = 0; $i <= $runs; $i++) {
                if ($before) {
                    $before();
                }
                [$status, $ms, $log] = $this->hit($kernel, $user, is_callable($uri) ? $uri() : $uri);
                if ($i > 0 || $runs === 1) {   // first run warms up caches and compiled views
                    $times[] = $ms;
                    $queries = count($log);
                    $lastLog = $log;
                }
            }
            sort($times);
            if (($slow = (int) $this->option('slow')) > 0) {
                usort($lastLog, fn ($a, $b) => $b['time'] <=> $a['time']);
                $this->line("<options=bold>{$label}</> (SQL ".round(array_sum(array_column($lastLog, 'time')), 1).' ms)');
                foreach (array_slice($lastLog, 0, $slow) as $q) {
                    $this->line('  '.str_pad((string) $q['time'], 7).' '.mb_substr(preg_replace('/\s+/', ' ', $q['query']), 0, 220));
                }
            }
            $rows[] = [$label, $status, number_format($times[intdiv(count($times), 2)], 1), number_format(max($times), 1), $queries];
        }

        $this->table(['Page', 'Status', 'Median ms', 'Max ms', 'Queries'], $rows);
        $this->line('Times are in-process (no web server, no network) on this machine; compare runs, not absolute numbers.');

        return collect($rows)->every(fn ($r) => $r[1] === 200) ? self::SUCCESS : self::FAILURE;
    }

    /** @return array{0: int, 1: float, 2: list<array{query: string, time: float}>} status, milliseconds, query log */
    private function hit(Kernel $kernel, User $user, string $uri): array
    {
        Auth::guard('web')->setUser($user);
        DB::flushQueryLog();
        DB::enableQueryLog();

        $started = hrtime(true);
        $request = Request::create($uri, 'GET');
        $response = $kernel->handle($request);
        $ms = (hrtime(true) - $started) / 1e6;

        $log = DB::getQueryLog();
        DB::disableQueryLog();
        $kernel->terminate($request, $response);

        return [$response->getStatusCode(), $ms, $log];
    }
}
