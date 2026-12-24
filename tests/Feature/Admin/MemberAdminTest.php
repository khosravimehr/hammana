<?php

namespace Tests\Feature\Admin;

use App\Modules\Admin\Livewire\UserShow;
use App\Modules\Identity\Enums\VerificationService;
use App\Modules\Identity\Services\IdentityVerificationService;
use Livewire\Livewire;
use Tests\TestCase;

class MemberAdminTest extends TestCase
{
    public function test_user_page_shows_profile_and_identity_without_sensitive_values(): void
    {
        $member = $this->completeMember(nationalId: '0123456789');
        app(IdentityVerificationService::class)->request($member, VerificationService::A);

        $html = $this->actingAs($this->staff('administrator'))->get("/admin/users/{$member->id}")
            ->assertOk()
            ->assertSee('پروفایل')
            ->assertSee('احراز هویت')
            ->assertSee('FAKE-A-')
            ->getContent();

        $this->assertStringNotContainsString('0123456789', $html);
        $this->assertStringNotContainsString($member->profile->birth_date->format('Y-m-d'), $html);
    }

    public function test_support_sees_identity_status_but_cannot_act(): void
    {
        $member = $this->completeMember(nationalId: '0010000021');
        app(IdentityVerificationService::class)->request($member, VerificationService::A);

        $this->actingAs($this->staff('support_operator'))->get("/admin/users/{$member->id}")
            ->assertOk()
            ->assertSee('خطای موقت سرویس')
            ->assertDontSee('استعلام دوباره')
            ->assertDontSee('تأیید دستی');

        $this->actingAs($this->staff('support_operator'))->get('/admin/identity')->assertOk()->assertSee('fake_timeout');
        $this->actingAs($this->staff('moderator'))->get('/admin/identity')->assertForbidden();
    }

    public function test_admin_retries_and_overrides_from_the_user_page(): void
    {
        $member = $this->completeMember(nationalId: '0010000021');
        app(IdentityVerificationService::class)->request($member, VerificationService::A);
        $admin = $this->staff('administrator');

        Livewire::actingAs($admin)->test(UserShow::class, ['user' => $member])
            ->call('retryIdentity', 'A')
            ->assertSet('noticeTone', 'success')
            ->call('openOverride', 'A')
            ->set('identityReason', 'کم')
            ->call('overrideIdentity')
            ->assertHasErrors('identityReason')
            ->set('identityReason', 'بررسی کارت ملی به‌صورت حضوری')
            ->call('overrideIdentity')
            ->assertHasNoErrors();

        $this->assertTrue(app(IdentityVerificationService::class)->isVerified($member, VerificationService::A));
    }

    public function test_dashboard_shows_phase_two_counters(): void
    {
        $this->actingAs($this->staff('administrator'))->get('/admin')
            ->assertOk()
            ->assertSee('عکس‌های در انتظار بررسی')
            ->assertSee('احراز هویت کامل');
    }
}
