<?php

namespace Tests\Feature\Performance;

use App\Models\User;
use App\Modules\Admin\Livewire\AuditLogIndex;
use App\Modules\Matching\Services\DiscoveryService;
use App\Modules\Members\Services\RelationshipService;
use App\Modules\Questionnaires\Models\Questionnaire;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 8 performance guards (docs/PERFORMANCE.md): the number of queries a page runs
 * must not grow with the amount of data (no N+1), and discovery's batched candidate
 * search must return exactly what a single query would.
 */
class QueryBudgetTest extends TestCase
{
    private function queries(User $user, string $uri): int
    {
        $this->actingAs($user)->get($uri)->assertOk();   // warm-up: compatibility cache, settings
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->get($uri)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    /** Adds members, verified identities, introductions and audit rows. */
    private function grow(User $viewer, int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $man = $this->completeMember(gender: 'male');
            $this->verifyIdentity($man);
            DB::table('introduction_requests')->insert([
                'sender_id' => $man->id, 'recipient_id' => $viewer->id, 'status' => 'rejected',
                'expires_at' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('audit_logs')->insert(['actor_id' => $man->id, 'action' => 'profile.updated', 'subject_type' => 'user', 'subject_id' => $man->id, 'created_at' => now()]);
        }
    }

    public function test_page_queries_do_not_grow_with_data(): void
    {
        $viewer = $this->completeMember(gender: 'female');
        $this->verifyIdentity($viewer);
        $admin = $this->staff('super_admin');
        $pages = [
            [$viewer, '/dashboard'], [$viewer, '/discover'], [$viewer, '/discover?sort=newest'], [$viewer, '/requests'],
            [$viewer, '/messages'], [$viewer, '/credits'], [$viewer, '/questionnaire'], [$viewer, '/questionnaire/'.Questionnaire::where('key', 'domain.lifestyle')->value('id').'/review'], [$admin, '/admin'], [$admin, '/admin/users'],
            [$admin, '/admin/audit'], [$admin, '/admin/introductions'],
        ];

        $this->grow($viewer, 3);
        $small = array_map(fn ($p) => $this->queries(...$p), $pages);
        $this->grow($viewer, 12);
        $large = array_map(fn ($p) => $this->queries(...$p), $pages);

        foreach ($pages as $i => [, $uri]) {
            $this->assertSame($small[$i], $large[$i], "{$uri}: {$small[$i]} queries with 3 extra members, {$large[$i]} with 15.");
            $this->assertLessThan(60, $large[$i], "{$uri} runs {$large[$i]} queries.");
        }
    }

    public function test_batched_candidate_search_skips_excluded_members_and_respects_the_cap(): void
    {
        $viewer = $this->completeMember(gender: 'female');
        $men = [];
        foreach (range(1, 6) as $i) {
            $men[$i] = $this->completeMember(['last_login_at' => now()->subHours($i)], 'male');   // $men[1] most recent
        }
        // The three most recently active men are excluded, so the first batch of three is empty.
        app(RelationshipService::class)->block($viewer, $men[1]->id);
        app(RelationshipService::class)->block($men[2], $viewer->id);
        DB::table('member_restrictions')->insert(['user_id' => $men[3]->id, 'type' => 'hidden', 'reason' => 'test', 'created_at' => now(), 'updated_at' => now()]);

        $discovery = app(DiscoveryService::class);
        $discovery->candidateCap = 3;
        $ids = collect($discovery->search($viewer, [], 'best', 1, 100)->items())->map(fn ($c) => $c['profile']->user_id)->sort()->values()->all();
        $this->assertSame([$men[4]->id, $men[5]->id, $men[6]->id], $ids);

        $discovery->candidateCap = 2;
        $ids = collect($discovery->search($viewer, [], 'best', 1, 100)->items())->map(fn ($c) => $c['profile']->user_id)->sort()->values()->all();
        $this->assertSame([$men[4]->id, $men[5]->id], $ids, 'The cap keeps the most recently active.');
    }

    public function test_audit_log_pages_without_counting_the_whole_table(): void
    {
        $admin = $this->staff('super_admin');
        DB::table('audit_logs')->insert(array_map(fn ($i) => ['action' => 'profile.updated', 'subject_type' => 'user', 'subject_id' => $i, 'created_at' => now()], range(1, 45)));

        DB::flushQueryLog();
        DB::enableQueryLog();
        $page = Livewire::actingAs($admin)->test(AuditLogIndex::class)->assertSee('بعدی')->assertDontSee('Next');
        $counts = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'count(*)') && str_contains($q['query'], 'audit_logs'));
        DB::disableQueryLog();
        $this->assertCount(0, $counts, 'No COUNT(*) over the audit log.');

        $page->call('nextPage')->assertSee('صفحه '.fa_num(2))->assertSee('قبلی');
    }
}
