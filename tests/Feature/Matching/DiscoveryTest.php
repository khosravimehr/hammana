<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Admin\Livewire\ReportIndex;
use App\Modules\Matching\Livewire\Discover;
use App\Modules\Matching\Livewire\MemberProfileView;
use App\Modules\Matching\Services\DiscoveryService;
use App\Modules\Members\Models\City;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Models\ProfilePhoto;
use App\Modules\Members\Services\RelationshipService;
use App\Modules\Moderation\Models\Report;
use App\Modules\Questionnaires\Models\Question;
use App\Support\Settings\Settings;
use Livewire\Livewire;
use Tests\TestCase;

class DiscoveryTest extends TestCase
{
    private function ids(User $viewer, array $filters = []): array
    {
        return collect(app(DiscoveryService::class)->search($viewer, $filters, 'best', 1, 100)->items())
            ->map(fn ($c) => $c['profile']->user_id)->sort()->values()->all();
    }

    private function answer(User $user, string $key, mixed $value): void
    {
        $this->storeAnswer($user, $key, $value);
    }

    public function test_viewer_needs_a_complete_profile(): void
    {
        $this->actingAs($this->member())->get('/discover')->assertOk()->assertSee('ابتدا پروفایل خود را کامل کنید');
    }

    public function test_only_eligible_members_are_listed(): void
    {
        $viewer = $this->completeMember(gender: 'female');
        $match = $this->completeMember(gender: 'male');
        $this->completeMember(gender: 'female');                                    // same gender
        $this->completeMember(['status' => 'suspended'], gender: 'male');           // suspended
        $this->member();                                                             // incomplete profile
        $staffOnly = User::factory()->withRole('moderator')->create();               // no member role
        MemberProfile::create(['user_id' => $staffOnly->id, 'gender' => 'male', 'birth_date' => now()->subYears(30)])->forceFill(['completed_at' => now()])->save();
        $blockedByViewer = $this->completeMember(gender: 'male');
        $blockerOfViewer = $this->completeMember(gender: 'male');
        app(RelationshipService::class)->block($viewer, $blockedByViewer->id);
        app(RelationshipService::class)->block($blockerOfViewer, $viewer->id);

        $this->assertSame([$match->id], $this->ids($viewer));
    }

    public function test_men_see_women_and_women_see_men(): void
    {
        $woman = $this->completeMember(gender: 'female');
        $man = $this->completeMember(gender: 'male');
        $otherMan = $this->completeMember(gender: 'male');

        $this->assertSame([$woman->id], $this->ids($man));
        $this->assertSame([$man->id, $otherMan->id], $this->ids($woman));
    }

    public function test_mandatory_rules_exclude_in_both_directions(): void
    {
        $viewer = $this->completeMember(gender: 'female');        // 28 years old
        $older = $this->completeMember(gender: 'male');
        $older->profile->update(['birth_date' => now()->subYears(45)]);
        $picky = $this->completeMember(gender: 'male');
        $fine = $this->completeMember(gender: 'male');

        $this->answer($viewer, 'pref_age_range', ['min' => 25, 'max' => 40]);   // excludes $older
        $this->answer($picky, 'pref_age_range', ['min' => 18, 'max' => 24]);    // $picky does not want a 28-year-old

        $this->assertSame([$fine->id], $this->ids($viewer));
    }

    public function test_filters(): void
    {
        $viewer = $this->completeMember(gender: 'female');
        $tehran = $this->completeMember(gender: 'male');
        $shirazMaster = $this->completeMember(gender: 'male');
        $shiraz = City::where('name', 'شیراز')->first();
        $shirazMaster->profile->update(['province_id' => $shiraz->province_id, 'city_id' => $shiraz->id, 'education' => 'master', 'birth_date' => now()->subYears(35)]);
        $this->verifyIdentity($tehran);

        $this->assertSame([$shirazMaster->id], $this->ids($viewer, ['province_id' => $shiraz->province_id]));
        $this->assertSame([$shirazMaster->id], $this->ids($viewer, ['education' => ['master']]));
        $this->assertSame([$shirazMaster->id], $this->ids($viewer, ['age_min' => 33, 'age_max' => 36]));
        $this->assertSame([$tehran->id], $this->ids($viewer, ['age_max' => 30]));
        $this->assertSame([$tehran->id], $this->ids($viewer, ['verified_only' => true]));
        $this->assertSame([], $this->ids($viewer, ['with_photo' => true]));
        // Filterable profile attribute (seeded "smoking" values are "no").
        $this->assertSame([$tehran->id, $shirazMaster->id], $this->ids($viewer, ['attr' => ['smoking' => 'no']]));
        $this->assertSame([], $this->ids($viewer, ['attr' => ['smoking' => 'yes']]));
        // Non-filterable attributes are ignored rather than trusted.
        $this->assertCount(2, $this->ids($viewer, ['attr' => ['housing' => 'owner']]));
    }

    public function test_discover_page_and_favorites(): void
    {
        $viewer = $this->completeMember(gender: 'female');
        $candidate = $this->completeMember(['first_name' => 'کاوه', 'last_name' => 'یزدانی'], gender: 'male');

        $this->actingAs($viewer)->get('/discover')->assertOk()->assertSee('کاوه')->assertDontSee('یزدانی')->assertDontSee($candidate->mobile);

        Livewire::actingAs($viewer)->test(Discover::class)->call('toggleFavorite', $candidate->profile->public_id);
        $this->assertTrue(app(RelationshipService::class)->isFavorite($viewer, $candidate->id));
        $this->actingAs($viewer)->get('/favorites')->assertOk()->assertSee('کاوه');
    }

    public function test_profile_page_respects_privacy(): void
    {
        $viewer = $this->completeMember(gender: 'female');
        $candidate = $this->completeMember(['first_name' => 'کاوه', 'last_name' => 'یزدانی'], gender: 'male', nationalId: '0123456789');
        $this->answer($candidate, 'favorite_book', 'سمفونی مردگان');   // public question
        $this->answer($candidate, 'siblings', 4);                        // private question
        $this->answer($candidate, 'life_priority', 'family');
        $this->answer($viewer, 'life_priority', 'family');

        $html = $this->actingAs($viewer)->get('/members/'.$candidate->profile->public_id)->assertOk()->getContent();

        $this->assertStringContainsString('کاوه', $html);
        $this->assertStringContainsString('سمفونی مردگان', $html);
        $this->assertStringContainsString('اولویت اصلی زندگی‌تان در سال‌های پیش رو یکسان است.', $html);
        $this->assertStringContainsString('پیش‌بینی قطعی', $html);
        foreach (['یزدانی', $candidate->mobile, '0123456789', 'چند خواهر و برادر', $candidate->profile->birth_date->format('Y-m-d')] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
    }

    public function test_profile_page_is_not_found_when_not_viewable(): void
    {
        $viewer = $this->completeMember(gender: 'female');
        $sameGender = $this->completeMember(gender: 'female');
        $blocked = $this->completeMember(gender: 'male');
        app(RelationshipService::class)->block($blocked, $viewer->id);

        $this->actingAs($viewer)->get('/members/'.$sameGender->profile->public_id)->assertNotFound();
        $this->actingAs($viewer)->get('/members/'.$blocked->profile->public_id)->assertNotFound();
        $this->actingAs($viewer)->get('/members/'.$viewer->profile->public_id)->assertNotFound();
        $this->actingAs($viewer)->get('/members/'.$blocked->id)->assertNotFound();  // numeric ids are not routes
    }

    public function test_blocking_hides_both_ways_and_removes_favorites(): void
    {
        $viewer = $this->completeMember(gender: 'female');
        $candidate = $this->completeMember(gender: 'male');
        app(RelationshipService::class)->toggleFavorite($viewer, $candidate->id);
        app(RelationshipService::class)->toggleFavorite($candidate, $viewer->id);

        Livewire::actingAs($viewer)->test(MemberProfileView::class, ['profile' => $candidate->profile])
            ->call('block')
            ->assertRedirect(route('discover'));

        $this->assertSame([], $this->ids($viewer));
        $this->assertSame([], $this->ids($candidate));
        $this->assertFalse(app(RelationshipService::class)->isFavorite($candidate, $viewer->id));

        app(RelationshipService::class)->unblock($viewer, $candidate->id);
        $this->assertSame([$candidate->id], $this->ids($viewer));
    }

    public function test_photos_on_cards_follow_the_photo_policy(): void
    {
        $viewer = $this->completeMember(gender: 'female');
        $candidate = $this->completeMember(gender: 'male');
        ProfilePhoto::create(['user_id' => $candidate->id, 'disk' => 'photos', 'path' => 'x.jpg', 'thumb_path' => 'x_t.jpg', 'width' => 400, 'height' => 400, 'size_bytes' => 1, 'status' => 'approved']);

        $card = fn () => app(DiscoveryService::class)->search($viewer, [], 'best', 1)->items()[0];
        $this->assertNull($card()['photo']);
        $this->assertTrue($card()['has_hidden_photo']);

        $this->verifyIdentity($viewer);
        $this->assertNotNull($card()['photo']);
    }

    public function test_reporting_and_moderation(): void
    {
        app(Settings::class)->set('reports.max_per_day', 1);
        $viewer = $this->completeMember(gender: 'female');
        $candidate = $this->completeMember(gender: 'male');
        $other = $this->completeMember(gender: 'male');

        Livewire::actingAs($viewer)->test(MemberProfileView::class, ['profile' => $candidate->profile])
            ->call('report')->assertHasErrors('category')
            ->set('category', 'scam')->set('description', 'درخواست پول کرد')
            ->call('report')->assertHasNoErrors()
            ->set('category', 'harassment')->set('description', 'دوباره پیام داد')
            ->call('report');

        // A second report about the same member is merged into the open one.
        $this->assertSame(1, Report::count());
        $this->assertStringContainsString('دوباره پیام داد', Report::first()->description);

        // Daily cap applies to new reports.
        Livewire::actingAs($viewer)->test(MemberProfileView::class, ['profile' => $other->profile])
            ->set('category', 'other')->call('report')->assertSet('noticeTone', 'warning');
        $this->assertSame(1, Report::count());

        $this->actingAs($this->member())->get('/admin/reports')->assertForbidden();
        $this->actingAs($this->staff('support_operator'))->get('/admin/reports')->assertOk()->assertSee('مزاحمت یا رفتار توهین‌آمیز');

        $report = Report::first();
        Livewire::actingAs($this->staff('support_operator'))->test(ReportIndex::class)
            ->call('open', $report->id)->set('note', 'بررسی شد')->call('close', 'resolved')->assertForbidden();

        Livewire::actingAs($this->staff('moderator'))->test(ReportIndex::class)
            ->call('open', $report->id)->call('close', 'resolved')->assertHasErrors('note')
            ->set('note', 'حساب تعلیق شد')->call('close', 'resolved')->assertHasNoErrors();

        $this->assertSame('resolved', $report->fresh()->status->value);
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.resolved', 'subject_id' => $candidate->id]);
    }

    public function test_browsing_is_for_members(): void
    {
        $this->get('/discover')->assertRedirect('/login');
        $this->actingAs($this->staff('administrator'))->get('/discover')->assertForbidden();
    }
}
