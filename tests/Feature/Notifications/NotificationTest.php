<?php

namespace Tests\Feature\Notifications;

use App\Modules\Admin\Livewire\NotificationTemplates;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Notifications\Livewire\NotificationCenter;
use App\Modules\Notifications\Notifications\MemberNotice;
use App\Modules\Notifications\Services\SmsService;
use App\Modules\Notifications\Services\TemplateService;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    public function test_admin_overrides_sms_templates_with_allowed_placeholders(): void
    {
        $admin = $this->staff('administrator');
        $user = $this->member();

        Livewire::actingAs($admin)->test(NotificationTemplates::class)
            ->set('texts.membership_expiring', 'عضویت شما :days روز دیگر تمام می‌شود :name')->call('save', 'membership_expiring')->assertHasErrors('texts.membership_expiring')
            ->set('texts.membership_expiring', 'یادآوری هم‌مانا: :days روز تا پایان عضویت.')->call('save', 'membership_expiring')->assertHasNoErrors();

        app(SmsService::class)->sendTemplate($user->mobile, 'membership_expiring', ['days' => '۳']);
        $this->assertSame('یادآوری هم‌مانا: ۳ روز تا پایان عضویت.', $this->sms->latestFor($user->mobile)['text']);

        Livewire::actingAs($admin)->test(NotificationTemplates::class)->call('restore', 'membership_expiring');
        app(SmsService::class)->sendTemplate($user->mobile, 'membership_expiring', ['days' => '۳']);
        $this->assertStringContainsString('تمدید', $this->sms->latestFor($user->mobile)['text']);
    }

    public function test_otp_templates_are_not_editable(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(TemplateService::class)->save('otp_registration', 'کد: :code', $this->staff('super_admin'));
    }

    public function test_template_editing_needs_permission(): void
    {
        $this->actingAs($this->staff('moderator'))->get('/admin/notification-templates')->assertForbidden();
        $this->expectException(AuthorizationException::class);
        app(TemplateService::class)->save('intro_received', 'متن', $this->staff('support_operator'));
    }

    public function test_notification_center(): void
    {
        $user = $this->member();
        $user->notify(new MemberNotice('test', 'پیام آزمایشی', route('wallet')));
        $user->notify(new MemberNotice('test', 'پیوند بیرونی', 'https://evil.example/phish'));

        $this->actingAs($user)->get('/notifications')->assertOk()->assertSee('پیام آزمایشی');

        $ids = $user->notifications()->get()->mapWithKeys(fn ($n) => [$n->data['message'] => $n->id]);
        Livewire::actingAs($user)->test(NotificationCenter::class)->call('open', $ids['پیام آزمایشی'])->assertRedirect(route('wallet'));
        Livewire::actingAs($user)->test(NotificationCenter::class)->call('open', $ids['پیوند بیرونی'])->assertNoRedirect();
        Livewire::actingAs($user)->test(NotificationCenter::class)->call('markAllRead');
        $this->assertSame(0, $user->unreadNotifications()->count());

        // Someone else's notification id is not found.
        Livewire::actingAs($this->member())->test(NotificationCenter::class)->call('open', $ids['پیام آزمایشی'])->assertNotFound();
    }

    public function test_membership_expiry_reminder_is_sent_once(): void
    {
        $user = $this->member();
        app(MembershipService::class)->extend($user->id, 2, 'admin', 'test', $user->id);

        $this->artisan('memberships:remind')->assertSuccessful();
        $this->artisan('memberships:remind')->assertSuccessful();

        $this->assertSame(1, $user->notifications()->where('data->kind', 'membership_expiring')->count());
        $this->assertStringContainsString('عضویت شما', $this->sms->latestFor($user->mobile)['text']);
    }
}
