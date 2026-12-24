<?php

namespace Tests\Feature\Counseling;

use App\Models\User;
use App\Modules\Admin\Livewire\CounselingAdmin;
use App\Modules\Counseling\Enums\CaseTopic;
use App\Modules\Counseling\Livewire\CounselorCase;
use App\Modules\Counseling\Livewire\Member\MyAppointments;
use App\Modules\Counseling\Models\CounselingAppointment;
use App\Modules\Counseling\Models\CounselingCase;
use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\CounselingNote;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Services\CounselingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Cases, consent and private notes (the part of counseling that predates appointments). */
class CounselingTest extends TestCase
{
    use BuildsCounseling;

    private CounselingCenter $center;

    private User $manager;

    private Counselor $counselorRow;

    private User $counselor;

    private User $otherCounselor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeClock();

        $this->center = $this->approvedCenter('مرکز مشاوره آرامش');
        $this->manager = $this->ownerOf($this->center);
        $this->counselorRow = $this->bookableCounselor($this->center);
        $this->counselor = $this->counselorRow->user;
        $this->otherCounselor = $this->bookableCounselor($this->approvedCenter('مرکز دیگر'), ['first_name' => 'سینا', 'last_name' => 'دیگری'])->user;
    }

    private function request(User $member, array $scope = ['profile']): CounselingCase
    {
        return app(CounselingService::class)->request($member, $this->center, null, CaseTopic::PreMarriage, 'می‌خواهم پیش از ازدواج مشاوره بگیرم', $scope);
    }

    public function test_center_and_counselor_accounts_land_on_their_panels(): void
    {
        $this->assertSame(route('center.dashboard'), $this->manager->homeRoute());
        $this->assertSame(route('counselor.index'), $this->counselor->homeRoute());

        // Neither browses members nor reaches the admin panel.
        foreach ([$this->manager, $this->counselor] as $user) {
            $this->actingAs($user)->get('/discover')->assertForbidden();
            $this->actingAs($user)->get('/admin')->assertForbidden();
        }
    }

    public function test_access_requires_referral_assignment_and_consent(): void
    {
        $member = $this->completeMember(['first_name' => 'نرگس', 'last_name' => 'صادقی']);
        $case = $this->request($member);
        $url = route('counselor.case', $case);

        // Manager of the center: yes. Unassigned counselor and other center: no.
        $this->actingAs($this->manager)->get($url)->assertOk()->assertSee('نرگس');
        $this->actingAs($this->counselor)->get($url)->assertNotFound();
        $this->actingAs($this->otherCounselor)->get($url)->assertNotFound();
        $this->actingAs($this->counselor)->get('/counselor')->assertOk()->assertDontSee('نرگس');

        Livewire::actingAs($this->manager)->test(CounselorCase::class, ['case' => $case])->set('assignTo', (string) $this->counselorRow->id)->call('accept')->assertSet('noticeTone', 'success');

        $this->actingAs($this->counselor)->get($url)->assertOk()->assertSee('می‌خواهم پیش از ازدواج')->assertDontSee('صادقی')->assertDontSee($member->mobile);
        $this->assertSame('counseling', $member->notifications()->latest('created_at')->first()->data['kind']);
    }

    public function test_only_consented_sections_are_shared(): void
    {
        $member = $this->completeMember();
        $this->storeAnswer($member, 'life_priority', 'family');
        $case = $this->request($member, ['profile']);

        $this->actingAs($this->manager)->get(route('counselor.case', $case))->assertOk()->assertDontSee('مهم‌ترین اولویت زندگی‌تان');

        $case2 = $this->request($this->completeMember(), ['questionnaire']);
        $this->actingAs($this->manager)->get(route('counselor.case', $case2))->assertOk()->assertSee('اطلاعات پروفایل به اشتراک گذاشته نشده است');
    }

    public function test_notes_are_encrypted_immutable_and_private(): void
    {
        $member = $this->completeMember();
        $case = $this->request($member);

        Livewire::actingAs($this->manager)->test(CounselorCase::class, ['case' => $case])->set('note', 'یادداشت محرمانه جلسه اول')->call('addNote')->assertSet('noticeTone', 'success');

        $note = CounselingNote::sole();
        $this->assertStringNotContainsString('محرمانه', DB::table('counseling_notes')->value('body'));
        $this->assertFalse(rescue(fn () => $note->update(['body' => 'x']), false, false));
        $this->actingAs($member)->get('/counseling/appointments')->assertOk()->assertDontSee('یادداشت محرمانه');
        $this->actingAs($this->staff('super_admin'))->get('/admin/counseling?tab=cases')->assertOk()->assertDontSee('یادداشت محرمانه');

        $this->expectException(AuthorizationException::class);
        app(CounselingService::class)->addNote($case, $this->otherCounselor, 'نفوذ');
    }

    public function test_revoking_consent_ends_access_immediately(): void
    {
        $member = $this->completeMember();
        $case = $this->request($member);
        $this->actingAs($this->manager)->get(route('counselor.case', $case))->assertOk();

        Livewire::actingAs($member)->test(MyAppointments::class)->call('revoke', $case->id);

        $this->assertSame('cancelled', $case->fresh()->status->value);
        $this->actingAs($this->manager)->get(route('counselor.case', $case))->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'counseling.consent_revoked']);
    }

    public function test_staff_referral_waits_for_member_consent(): void
    {
        $member = $this->completeMember();
        $case = app(CounselingService::class)->refer($this->staff('administrator'), $member, $this->center, CaseTopic::PreMarriage, null);

        $this->assertSame('awaiting_consent', $case->status->value);
        $this->actingAs($this->manager)->get(route('counselor.case', $case))->assertNotFound();
        $this->actingAs($member)->get('/counseling/appointments')->assertSee('رضایت خود را ثبت کنید');

        Livewire::actingAs($member)->test(MyAppointments::class)->set("consentScope.{$case->id}", ['profile'])->call('giveConsent', $case->id);
        $this->assertSame('requested', $case->fresh()->status->value);
        $this->actingAs($this->manager)->get(route('counselor.case', $case))->assertOk();
    }

    public function test_center_schedules_a_session_from_a_case_and_notifies_the_member(): void
    {
        $member = $this->completeMember();
        $case = $this->request($member);
        app(CounselingService::class)->accept($case, $this->manager, $this->counselorRow->id);

        // A free slot of the assigned counselor (the next day 09:00, online).
        Livewire::actingAs($this->counselor)->test(CounselorCase::class, ['case' => $case->fresh()])
            ->set('mode', 'online')->call('scheduleAt', '2026-12-06 09:00:00')->assertSet('noticeTone', 'success');

        $appointment = CounselingAppointment::sole();
        $this->assertSame('confirmed', $appointment->status->value);
        $this->assertSame('online', $appointment->method->value);
        $this->assertSame('in_progress', $case->fresh()->status->value);
        $this->assertTrue($member->notifications()->get()->contains(fn ($n) => str_contains($n->data['message'], 'جلسه مشاوره شما')));
        $this->actingAs($member)->get('/counseling/appointments')->assertSee('آنلاین');

        // A taken slot cannot be scheduled twice.
        Livewire::actingAs($this->counselor)->test(CounselorCase::class, ['case' => $case->fresh()])
            ->set('mode', 'online')->call('scheduleAt', '2026-12-06 09:00:00')->assertSet('noticeTone', 'danger');
        $this->assertSame(1, CounselingAppointment::count());
    }

    public function test_admin_counseling_screen_permissions(): void
    {
        $this->actingAs($this->staff('administrator'))->get('/admin/counseling')->assertOk()->assertSee('مرکز مشاوره آرامش');
        // Support may look (counseling.view) but not create, configure or cancel.
        $support = $this->staff('support_operator');
        $this->actingAs($support)->get('/admin/counseling')->assertOk()->assertDontSee('wire:click="openCreate"', false);
        Livewire::actingAs($support)->test(CounselingAdmin::class)->call('openCreate')->assertForbidden();
        $this->actingAs($this->completeMember())->get('/admin/counseling')->assertForbidden();
    }

    public function test_admin_creates_a_center_through_the_same_registration_form(): void
    {
        $admin = $this->staff('administrator');
        Livewire::actingAs($admin)->test(CounselingAdmin::class)
            ->call('openCreate')
            ->set('newCenterName', 'مرکز مهر')
            ->call('createCenter')
            ->assertHasNoErrors();

        $center = CounselingCenter::where('name', 'مرکز مهر')->firstOrFail();
        $this->assertSame('draft', $center->status->value);
        $this->assertSame('admin', $center->source);
        $this->assertDatabaseHas('audit_logs', ['action' => 'counseling.center_created', 'subject_id' => $center->id]);
        $this->assertDatabaseHas('counseling_status_events', ['subject_type' => 'center', 'subject_id' => $center->id, 'to_status' => 'draft']);
        $this->actingAs($admin)->get(route('admin.counseling.center.edit', $center))->assertOk()->assertSee('مرکز مهر');
    }
}
