<?php

namespace Tests\Feature\Accounts;

use App\Modules\Accounts\Enums\UserStatus;
use App\Modules\Accounts\Services\AccountStatusService;
use App\Modules\Admin\Livewire\UserShow;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class SuspensionTest extends TestCase
{
    public function test_admin_suspends_and_reactivates_a_member_with_audit_and_sms(): void
    {
        $admin = $this->staff('administrator');
        $member = $this->member(['mobile' => '09121234567']);
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $member->id, 'payload' => '', 'last_activity' => now()->timestamp]);

        Livewire::actingAs($admin)->test(UserShow::class, ['user' => $member])
            ->set('reason', 'ارسال پیام‌های تبلیغاتی')
            ->call('suspend')
            ->assertHasNoErrors()
            ->assertSet('noticeTone', 'success');

        $member->refresh();
        $this->assertSame(UserStatus::Suspended, $member->status);
        $this->assertSame('ارسال پیام‌های تبلیغاتی', $member->suspension_reason);
        $this->assertDatabaseMissing('sessions', ['id' => 's1']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.suspended', 'subject_id' => $member->id, 'actor_id' => $admin->id]);
        $this->assertStringContainsString('تعلیق', $this->sms->latestFor('09121234567')['text']);

        Livewire::actingAs($admin)->test(UserShow::class, ['user' => $member])->call('reactivate')->assertHasNoErrors();

        $this->assertSame(UserStatus::Active, $member->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.reactivated', 'subject_id' => $member->id]);
    }

    public function test_reason_is_required(): void
    {
        Livewire::actingAs($this->staff('administrator'))
            ->test(UserShow::class, ['user' => $this->member()])
            ->set('reason', '')
            ->call('suspend')
            ->assertHasErrors(['reason']);
    }

    public function test_suspended_user_is_logged_out_on_next_request(): void
    {
        $member = $this->member();

        $this->actingAs($member)->get('/dashboard')->assertOk();

        $member->forceFill(['status' => UserStatus::Suspended])->save();

        $this->get('/dashboard')->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_staff_without_permission_cannot_suspend(): void
    {
        $support = $this->staff('support_operator');
        $member = $this->member();

        Livewire::actingAs($support)->test(UserShow::class, ['user' => $member])
            ->set('reason', 'دلیل آزمایشی تعلیق')
            ->call('suspend')
            ->assertSet('noticeTone', 'danger');

        $this->assertSame(UserStatus::Active, $member->fresh()->status);
    }

    public function test_administrator_cannot_suspend_staff_or_self(): void
    {
        $admin = $this->staff('administrator');
        $moderator = $this->staff('moderator');
        $service = app(AccountStatusService::class);

        foreach ([$moderator, $admin] as $target) {
            try {
                $service->suspend($target, 'دلیل آزمایشی تعلیق', $admin);
                $this->fail('Expected AuthorizationException.');
            } catch (AuthorizationException) {
                $this->assertSame(UserStatus::Active, $target->fresh()->status);
            }
        }
    }

    public function test_super_admin_can_suspend_staff(): void
    {
        $moderator = $this->staff('moderator');

        app(AccountStatusService::class)->suspend($moderator, 'دلیل آزمایشی تعلیق', $this->staff('super_admin'));

        $this->assertSame(UserStatus::Suspended, $moderator->fresh()->status);
    }
}
