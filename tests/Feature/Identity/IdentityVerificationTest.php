<?php

namespace Tests\Feature\Identity;

use App\Modules\Admin\Livewire\IdentityVerificationIndex;
use App\Modules\Admin\Livewire\SettingsEditor;
use App\Modules\Admin\Livewire\UserShow;

use App\Modules\Identity\Enums\VerificationService;
use App\Modules\Identity\Enums\VerificationStatus;
use App\Modules\Identity\Exceptions\IdentityActionRefused;
use App\Modules\Identity\Livewire\IdentityCenter;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Identity\Models\IdentityVerificationAttempt;
use App\Modules\Identity\Services\IdentityVerificationService;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Services\ProfileService;
use App\Support\Audit\AuditLog;
use App\Support\Settings\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class IdentityVerificationTest extends TestCase
{
    private const VALID_ID = '0123456789';

    private function service(): IdentityVerificationService
    {
        return app(IdentityVerificationService::class);
    }

    private function stateOf($user, string $service): VerificationStatus
    {
        return $this->service()->state($user, VerificationService::from($service))->status;
    }

    public function test_national_id_is_stored_encrypted_with_a_keyed_hash(): void
    {
        $user = $this->completeMember(nationalId: '012-345-6789');

        $raw = DB::table('member_profiles')->where('user_id', $user->id)->first();
        $this->assertNotSame(self::VALID_ID, $raw->national_id);
        $this->assertStringNotContainsString(self::VALID_ID, $raw->national_id);
        $this->assertSame(64, strlen($raw->national_id_hash));
        $this->assertSame(self::VALID_ID, MemberProfile::where('user_id', $user->id)->first()->national_id);
        $this->assertArrayNotHasKey('national_id', MemberProfile::where('user_id', $user->id)->first()->toArray());
    }

    public function test_invalid_national_id_is_refused(): void
    {
        $user = $this->completeMember();

        $this->expectExceptionObject(new IdentityActionRefused('invalid_national_id'));
        app(ProfileService::class)->setNationalId($user, '1234567890');
    }

    public function test_a_national_id_can_belong_to_one_account_only(): void
    {
        $this->completeMember(nationalId: self::VALID_ID);
        $other = $this->completeMember();

        try {
            app(ProfileService::class)->setNationalId($other, '۰۱۲۳۴۵۶۷۸۹');
            $this->fail('Duplicate national ID was accepted.');
        } catch (IdentityActionRefused $e) {
            $this->assertSame('duplicate', $e->reason);
            $this->assertStringNotContainsString('ثبت شده', $e->userMessage()); // generic wording
        }

        $log = AuditLog::where('action', 'identity.duplicate_national_id')->firstOrFail();
        $this->assertStringNotContainsString(self::VALID_ID, json_encode($log->properties));
        $this->assertNull(MemberProfile::where('user_id', $other->id)->value('national_id_hash'));
    }

    public function test_service_a_needs_national_id_and_birth_date(): void
    {
        $user = $this->completeMember();

        $this->expectExceptionObject(new IdentityActionRefused('missing_data'));
        $this->service()->request($user, VerificationService::A);
    }

    public function test_service_b_requires_service_a(): void
    {
        $user = $this->completeMember(nationalId: self::VALID_ID);

        $this->expectExceptionObject(new IdentityActionRefused('requires_a'));
        $this->service()->request($user, VerificationService::B);
    }

    public function test_successful_a_continues_to_b_and_fully_verifies(): void
    {
        $user = $this->completeMember(nationalId: self::VALID_ID);

        $this->service()->request($user, VerificationService::A);

        $this->assertSame(VerificationStatus::Verified, $this->stateOf($user, 'A'));
        $this->assertSame(VerificationStatus::Verified, $this->stateOf($user, 'B'));
        $this->assertTrue($this->service()->isFullyVerified($user));
        $this->assertTrue($this->service()->identityLocked($user));
        $this->assertSame(2, IdentityVerificationAttempt::where('user_id', $user->id)->count());
        $this->assertStringStartsWith('FAKE-A-', $this->service()->state($user, VerificationService::A)->provider_reference);
        $this->assertSame(2, $user->notifications()->count());
    }

    public function test_not_found_is_a_definitive_failure(): void
    {
        $user = $this->completeMember(nationalId: '0010000003');

        $this->service()->request($user, VerificationService::A);

        $state = $this->service()->state($user, VerificationService::A);
        $this->assertSame(VerificationStatus::Failed, $state->status);
        $this->assertSame('not_found', $state->result_code);
        $this->assertNull($state->next_retry_at);
        $this->assertSame(VerificationStatus::Unverified, $this->stateOf($user, 'B'));
    }

    public function test_registry_names_that_differ_from_the_profile_fail(): void
    {
        $user = $this->completeMember(nationalId: '0010000011');

        $this->service()->request($user, VerificationService::A);

        $state = $this->service()->state($user, VerificationService::A);
        $this->assertSame(VerificationStatus::Failed, $state->status);
        $this->assertSame('name_mismatch', $state->result_code);
        // Registry names are never stored.
        $this->assertDatabaseMissing('identity_verifications', ['provider_reference' => 'نام‌ثبتی']);
    }

    public function test_temporary_provider_errors_are_retried_with_backoff_and_never_fail(): void
    {
        $this->travelTo(now()->startOfMinute());
        $user = $this->completeMember(nationalId: '0010000021');

        $this->service()->request($user, VerificationService::A);

        $state = $this->service()->state($user, VerificationService::A);
        $this->assertSame(VerificationStatus::Error, $state->status);
        $this->assertSame('fake_timeout', $state->result_code);
        $this->assertEquals(now()->addMinutes(5), $state->next_retry_at);

        // Not due yet.
        $this->assertSame(0, $this->service()->retryDue());

        $this->travel(5)->minutes();
        $this->artisan('identity:retry-due')->assertSuccessful();

        $state->refresh();
        $this->assertSame(VerificationStatus::Error, $state->status);
        $this->assertSame(1, $state->auto_retries);
        $this->assertEquals(now()->addMinutes(10), $state->next_retry_at);
        $this->assertSame(2, $state->attempts);
        $this->assertSame(1, IdentityVerificationAttempt::where(['user_id' => $user->id, 'trigger' => 'auto_retry'])->count());

        // After the configured maximum, only manual retries remain.
        $state->forceFill(['auto_retries' => (int) setting('identity.auto_retry_max'), 'next_retry_at' => now()])->save();
        $this->service()->retryDue();
        $this->assertNull($state->refresh()->next_retry_at);
        $this->assertSame(VerificationStatus::Error, $state->status);
    }

    public function test_service_b_mismatch_fails_with_mobile_code(): void
    {
        $user = $this->completeMember(nationalId: '0010000038');

        $this->service()->request($user, VerificationService::A);

        $this->assertSame(VerificationStatus::Verified, $this->stateOf($user, 'A'));
        $state = $this->service()->state($user, VerificationService::B);
        $this->assertSame(VerificationStatus::Failed, $state->status);
        $this->assertSame('mobile_mismatch', $state->result_code);
        $this->assertFalse($this->service()->isFullyVerified($user));
    }

    public function test_member_attempts_are_limited_per_day(): void
    {
        app(Settings::class)->set('identity.max_member_attempts_per_day', 2);
        $user = $this->completeMember(nationalId: '0010000003');

        $this->service()->request($user, VerificationService::A);
        $this->service()->request($user, VerificationService::A);

        $this->expectExceptionObject(new IdentityActionRefused('daily_limit'));
        $this->service()->request($user, VerificationService::A);
    }

    public function test_identity_data_is_locked_after_service_a(): void
    {
        $user = $this->completeMember(nationalId: self::VALID_ID);
        $this->service()->request($user, VerificationService::A);

        $this->expectExceptionObject(new IdentityActionRefused('locked'));
        app(ProfileService::class)->setNationalId($user, '0234567899');
    }

    public function test_changing_identity_data_before_verification_resets_earlier_results(): void
    {
        $user = $this->completeMember(nationalId: '0010000003');
        $this->service()->request($user, VerificationService::A);
        $this->assertSame(VerificationStatus::Failed, $this->stateOf($user, 'A'));

        app(ProfileService::class)->setNationalId($user, self::VALID_ID);

        $this->assertSame(VerificationStatus::Unverified, $this->stateOf($user, 'A'));
    }

    public function test_admin_retry_needs_permission(): void
    {
        $user = $this->completeMember(nationalId: '0010000021');
        $this->service()->request($user, VerificationService::A);
        $state = $this->service()->state($user, VerificationService::A);

        try {
            $this->service()->retry($state, $this->staff('moderator'));
            $this->fail('Moderator could retry.');
        } catch (AuthorizationException) {
        }

        $this->service()->retry($state, $this->staff('administrator'));
        $this->assertSame(1, IdentityVerificationAttempt::where(['user_id' => $user->id, 'trigger' => 'admin'])->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.retry_requested', 'subject_id' => $user->id]);
    }

    public function test_admin_selects_each_live_adapter_separately_while_member_automation_is_off(): void
    {
        app(Settings::class)->set('identity.direct_lookup', false);
        config([
            'zaryab.identity.driver_a' => 'zohal', 'zaryab.identity.driver_b' => 'zohal',
            'zaryab.identity.zohal.token' => 'test-only', 'zaryab.identity.zohal.base_url' => 'https://identity.test',
            'zaryab.identity.zohal.paths' => ['national_identity' => 'registry', 'shahkar' => 'shahkar'],
        ]);
        $member = $this->completeMember(nationalId: self::VALID_ID);
        $admin = $this->staff('administrator');
        Http::preventStrayRequests();
        Http::fake([
            'https://identity.test/registry' => Http::response(['result' => 1, 'response_body' => ['data' => [
                'first_name' => $member->first_name, 'last_name' => $member->last_name, 'matched' => true,
            ]]]),
            'https://identity.test/shahkar' => Http::response(['result' => 1, 'response_body' => ['data' => ['matched' => true]]]),
        ]);
        $this->service()->request($member, VerificationService::A);
        $page = Livewire::actingAs($admin)->test(UserShow::class, ['user' => $member])
            ->assertSee('استعلام کد ملی و تاریخ تولد')->assertSee('ثبت نتیجه بررسی دستی')
            ->call('lookupIdentity', 'B')->assertSet('noticeTone', 'danger');
        Http::assertNothingSent();
        $page->call('lookupIdentity', 'A')->assertSee('استعلام مالکیت موبایل از شاهکار')->assertDontSee(self::VALID_ID);
        Http::assertSentCount(1);
        $this->assertSame(VerificationStatus::Verified, $this->stateOf($member, 'A'));
        $this->assertSame(VerificationStatus::Unverified, $this->stateOf($member, 'B'));
        $page->call('lookupIdentity', 'B')->assertSet('noticeTone', 'success');
        Http::assertSent(fn ($request) => $request->url() === 'https://identity.test/shahkar'
            && $request['mobile'] === $member->mobile && $request['national_code'] === self::VALID_ID);
        $this->assertTrue($this->service()->isFullyVerified($member));
        $page->call('lookupIdentity', 'B')->assertSet('noticeTone', 'danger');
        Http::assertSentCount(2);
        $this->assertSame(2, IdentityVerificationAttempt::where('trigger', 'admin_direct')->where('actor_id', $admin->id)->count());
        $this->assertSame(2, AuditLog::where('action', 'identity.lookup_requested')->count());
    }

    public function test_admin_can_mix_manual_identity_with_direct_ownership_and_reject_without_a_submission(): void
    {
        $member = $this->completeMember(nationalId: self::VALID_ID);
        $page = Livewire::actingAs($this->staff('administrator'))->test(UserShow::class, ['user' => $member]);
        $page->call('openOverride', 'A')->set('reviewResult', 'reject')->set('identityReason', 'نیاز به اصلاح مشخصات')->call('overrideIdentity');
        $this->assertSame(VerificationStatus::Failed, $this->stateOf($member, 'A'));
        $page->call('openOverride', 'A')->set('reviewResult', 'approve')->set('identityReason', 'مشخصات بررسی شد')->call('overrideIdentity');
        $this->assertFalse($this->service()->isFullyVerified($member));
        $page->call('lookupIdentity', 'B')->assertSet('noticeTone', 'success');
        $this->assertTrue($this->service()->isFullyVerified($member));
    }

    public function test_direct_admin_lookup_requires_permission_and_does_not_replace_manual_review_when_unconfigured(): void
    {
        app(Settings::class)->set('identity.direct_lookup', false);
        $member = $this->completeMember(nationalId: self::VALID_ID);
        $row = $this->service()->request($member, VerificationService::A);
        Livewire::actingAs($this->staff('support_operator'))->test(UserShow::class, ['user' => $member])
            ->call('lookupIdentity', 'A')->assertForbidden();
        config(['zaryab.identity.driver_a' => 'zohal', 'zaryab.identity.zohal.token' => null]);
        Livewire::actingAs($this->staff('administrator'))->test(UserShow::class, ['user' => $member])
            ->assertSee('سرویس این مرحله پیکربندی نشده')->call('lookupIdentity', 'A')->assertSet('noticeTone', 'danger');
        $this->assertTrue($row->fresh()->awaitingReview());
    }

    public function test_abandoned_direct_job_cannot_authorize_a_later_request(): void
    {
        Queue::fake();
        $member = $this->completeMember(nationalId: self::VALID_ID);
        $admin = $this->staff('administrator');
        $row = $this->service()->request($member, VerificationService::A, 'admin_direct', $admin);
        $oldKey = $row->result_code;
        $this->travel(20)->minutes();
        $this->service()->retryDue();
        $this->assertSame(VerificationStatus::Error, $row->refresh()->status);
        $this->service()->request($member, VerificationService::A, 'admin_direct', $admin);
        $this->service()->process($row->id, 'admin_direct', $admin->id, $oldKey);
        $this->assertSame(VerificationStatus::Pending, $row->refresh()->status);
        $this->assertSame(0, $row->attemptLog()->count());
    }

    public function test_missing_provider_credentials_route_the_request_to_manual_review(): void
    {
        config(['zaryab.identity.driver_b' => 'zohal', 'zaryab.identity.zohal.token' => null]);
        $member = $this->completeMember(nationalId: self::VALID_ID);
        $row = $this->service()->request($member, VerificationService::A);
        $this->assertTrue($row->awaitingReview());
        $this->assertFalse($this->service()->isFullyVerified($member));
    }

    public function test_queued_lookup_switches_to_review_before_provider_resolution(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $member = $this->completeMember(nationalId: self::VALID_ID);
        $row = $this->service()->request($member, VerificationService::A);
        $this->assertFalse($row->awaitingReview());
        app(Settings::class)->set('identity.direct_lookup', false);
        $this->service()->process($row->id, 'member');
        $this->assertTrue($row->refresh()->awaitingReview());
        Livewire::actingAs($this->staff('administrator'))->test(IdentityVerificationIndex::class)
            ->set('status', 'manual_pending')->assertSee($member->fullName())->assertDontSee(self::VALID_ID);
    }

    public function test_manual_mode_holds_both_steps_until_separate_decisions(): void
    {
        $admin = $this->staff('administrator');
        Livewire::actingAs($admin)->test(SettingsEditor::class)
            ->assertSee('شاهکار')->set('values.identity__direct_lookup', false)->call('save')->assertHasNoErrors();
        config(['zaryab.identity.driver_a' => 'zohal', 'zaryab.identity.driver_b' => 'zohal', 'zaryab.identity.zohal.token' => null]);
        $member = $this->completeMember(nationalId: self::VALID_ID);
        Livewire::actingAs($member)->test(IdentityCenter::class)
            ->call('start', 'A')->assertSee('درخواست شما ثبت شده و در حال بررسی است')
            ->assertDontSee('در حال استعلام از سرویس')->assertDontSee(self::VALID_ID);
        $this->travel(20)->minutes();
        $this->assertSame(0, $this->service()->retryDue());
        $this->assertSame(1, $this->service()->memberAttemptsToday($member, VerificationService::A));
        Livewire::actingAs($this->staff('support_operator'))->test(UserShow::class, ['user' => $member])
            ->call('openOverride', 'A')->assertForbidden();
        $page = Livewire::actingAs($admin)->test(UserShow::class, ['user' => $member])
            ->assertSee('ثبت نتیجه بررسی')->call('openOverride', 'A')
            ->call('overrideIdentity')->assertHasErrors('reviewResult')
            ->set('reviewResult', 'approve')->set('identityReason', 'تطبیق مشخصات هویتی')
            ->call('overrideIdentity')->assertHasNoErrors();
        $this->assertFalse($this->service()->isFullyVerified($member));
        $this->assertTrue($this->service()->state($member, VerificationService::B)->awaitingReview());
        $page->call('openOverride', 'B')->set('reviewResult', 'approve')
            ->set('identityReason', 'مالکیت سیم کارت بررسی شد')->call('overrideIdentity')->assertHasNoErrors();
        $this->assertTrue($this->service()->isFullyVerified($member));
        $this->assertSame(2, IdentityVerificationAttempt::where('actor_id', $admin->id)->where('outcome', 'verified')->count());
    }

    public function test_manual_rejection_and_resubmission_invalidate_an_open_review(): void
    {
        app(Settings::class)->set('identity.direct_lookup', false);
        $user = $this->completeMember(nationalId: self::VALID_ID);
        $admin = $this->staff('administrator');
        $row = $this->service()->request($user, VerificationService::A);
        $old = $row->attemptLog()->value('id');
        Livewire::actingAs($admin)->test(UserShow::class, ['user' => $user])
            ->call('openOverride', 'A')->set('reviewResult', 'reject')
            ->set('identityReason', 'عدم تطابق مشخصات')->call('overrideIdentity')->assertHasNoErrors();
        $this->assertSame(VerificationStatus::Failed, $row->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.rejected', 'subject_id' => $user->id]);
        $this->service()->request($user, VerificationService::A);
        app(Settings::class)->set('identity.direct_lookup', true);
        $this->service()->process($row->id, 'auto_retry');
        $this->assertTrue($row->refresh()->awaitingReview());
        $this->expectException(IdentityActionRefused::class);
        $this->service()->override($user, VerificationService::A, $admin, 'درخواست قبلی', $old);
    }

    public function test_admin_override_and_reset_are_audited(): void
    {
        $user = $this->completeMember(nationalId: '0010000003');
        $admin = $this->staff('administrator');

        try {
            $this->service()->override($user, VerificationService::A, $this->staff('support_operator'), 'بررسی مدارک حضوری');
            $this->fail('Support operator could override.');
        } catch (AuthorizationException) {
        }

        $this->service()->override($user, VerificationService::A, $admin, 'بررسی مدارک حضوری در دفتر');
        $state = $this->service()->state($user, VerificationService::A);
        $this->assertTrue($state->isVerified());
        $this->assertSame($admin->id, $state->overridden_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.overridden', 'subject_id' => $user->id]);

        $this->service()->reset($user, $admin, 'اصلاح تاریخ تولد به درخواست عضو');
        $this->assertSame(VerificationStatus::Unverified, $this->stateOf($user, 'A'));
        $this->assertFalse($this->service()->identityLocked($user));
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.reset', 'subject_id' => $user->id]);
    }

    public function test_result_for_stale_data_is_discarded(): void
    {
        $user = $this->completeMember(nationalId: self::VALID_ID);
        $verification = IdentityVerification::create(['user_id' => $user->id, 'service' => 'A']);
        $verification->forceFill(['status' => 'pending', 'subject_hash' => str_repeat('0', 64)])->save();

        $this->service()->process($verification->id, 'member');

        $this->assertSame(VerificationStatus::Unverified, $verification->refresh()->status);
        $this->assertSame(0, IdentityVerificationAttempt::count());
    }

    public function test_identity_page_shows_masked_national_id_only(): void
    {
        $user = $this->completeMember(nationalId: self::VALID_ID);

        $html = $this->actingAs($user)->get('/identity')->assertOk()->getContent();

        $this->assertStringNotContainsString(self::VALID_ID, $html);
        $this->assertStringContainsString('۷۸۹', $html);
        $this->assertStringContainsString('شروع استعلام', $html);
    }

    public function test_member_runs_verification_from_the_identity_page(): void
    {
        $user = $this->completeMember();

        Livewire::actingAs($user)->test(IdentityCenter::class)
            ->set('nationalId', '0010000000')
            ->call('saveNationalId')
            ->assertHasErrors('nationalId')
            ->set('nationalId', self::VALID_ID)
            ->call('saveNationalId')
            ->assertHasNoErrors()
            ->assertSet('nationalId', '')
            ->call('start', 'A')
            ->assertSee('تأییدشده');

        $this->assertTrue($this->service()->isFullyVerified($user));
    }

    public function test_staff_without_member_role_cannot_open_identity_page(): void
    {
        $this->actingAs($this->staff('support_operator'))->get('/identity')->assertForbidden();
    }
}
