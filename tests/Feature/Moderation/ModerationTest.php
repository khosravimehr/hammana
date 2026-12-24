<?php

namespace Tests\Feature\Moderation;

use App\Models\User;
use App\Modules\Admin\Livewire\UserShow;
use App\Modules\Introductions\Exceptions\IntroductionRefused;
use App\Modules\Introductions\Services\IntroductionService;
use App\Modules\Matching\Services\DiscoveryService;
use App\Modules\Membership\Enums\LotKind;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Messaging\Exceptions\MessageRefused;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Services\MessagingService;
use App\Modules\Moderation\Enums\ReportCategory;
use App\Modules\Moderation\Enums\RestrictionType;
use App\Modules\Moderation\Models\MemberRestriction;
use App\Modules\Moderation\Models\MemberWarning;
use App\Modules\Moderation\Services\ModerationService;
use App\Modules\Moderation\Services\ReportService;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use Tests\TestCase;

class ModerationTest extends TestCase
{
    private function ready(string $gender, array $attributes = []): User
    {
        $user = $this->completeMember($attributes, $gender);
        $this->verifyIdentity($user);
        app(MembershipService::class)->extend($user->id, 60, 'admin', 'test', $user->id);
        app(CreditLedger::class)->grant($user->id, LotKind::Paid, 5, null, 'c:'.$user->id);

        return $user;
    }

    public function test_moderator_warns_and_the_member_acknowledges(): void
    {
        $member = $this->completeMember();
        $moderator = $this->staff('moderator');

        Livewire::actingAs($moderator)->test(UserShow::class, ['user' => $member])
            ->set('warnMessage', 'کوتاه')->call('warn')->assertHasErrors('warnMessage')
            ->set('warnMessage', 'لطفاً در پیام‌ها ادب را رعایت کنید؛ تکرار به محدودیت حساب می‌رسد.')->call('warn')
            ->assertSet('noticeTone', 'success');

        $warning = MemberWarning::sole();
        $this->assertStringContainsString('حساب شما', $this->sms->latestFor($member->mobile)['text']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderation.warned', 'subject_id' => $member->id, 'actor_id' => $moderator->id]);

        $this->actingAs($member)->get('/dashboard')->assertOk()->assertSee('ادب را رعایت کنید');

        // Someone else cannot acknowledge it; the owner can.
        $this->actingAs($this->member())->post(route('warnings.acknowledge', $warning->id))->assertNotFound();
        $this->actingAs($member)->post(route('warnings.acknowledge', $warning->id))->assertRedirect(route('dashboard'));
        $this->assertNotNull($warning->fresh()->acknowledged_at);
        $this->actingAs($member)->get('/dashboard')->assertDontSee('ادب را رعایت کنید');
    }

    public function test_introduction_restriction_blocks_sending_and_accepting_until_lifted(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');
        $moderation = app(ModerationService::class);
        $intros = app(IntroductionService::class);

        $request = $intros->send($b, $a)['request'];
        $restriction = $moderation->restrict($a, RestrictionType::Introductions, 'ارسال درخواست‌های پیاپی', 7, $this->staff('moderator'));

        foreach ([fn () => $intros->accept($request, $a), fn () => $intros->send($a, $this->ready('male'))] as $attempt) {
            try {
                $attempt();
                $this->fail('A restricted member must not send or accept.');
            } catch (IntroductionRefused $e) {
                $this->assertSame('restricted', $e->reason);
            }
        }
        $this->actingAs($a)->get('/dashboard')->assertSee('نمی‌توانید درخواست آشنایی بفرستید');

        $moderation->lift($restriction, $this->staff('moderator'), 'بررسی شد');
        $this->assertSame('accepted', $intros->accept($request->fresh(), $a)->status->value);
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderation.restriction_lifted']);
    }

    public function test_messaging_restriction_blocks_messages_only(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');
        $request = app(IntroductionService::class)->send($a, $b)['request'];
        app(IntroductionService::class)->accept($request, $b);
        $conversation = Conversation::where('introduction_request_id', $request->id)->firstOrFail();

        app(ModerationService::class)->restrict($b, RestrictionType::Messaging, 'پیام نامناسب', null, $this->staff('moderator'));

        $this->expectException(MessageRefused::class);
        try {
            app(MessagingService::class)->send($conversation, $b, 'سلام');
        } finally {
            // The other member can still write.
            app(MessagingService::class)->send($conversation, $a, 'سلام');
        }
    }

    public function test_hidden_restriction_removes_the_member_from_discovery_and_expires(): void
    {
        $viewer = $this->completeMember([], 'male');
        $hidden = $this->completeMember([], 'female');
        $discovery = app(DiscoveryService::class);
        $this->assertTrue($discovery->eligible($viewer)->where('u.id', $hidden->id)->exists());

        app(ModerationService::class)->restrict($hidden, RestrictionType::Hidden, 'عکس و متن نامناسب', 3, $this->staff('moderator'));
        $this->assertFalse($discovery->eligible($viewer)->where('u.id', $hidden->id)->exists());

        $this->travel(4)->days();
        $this->assertTrue($discovery->eligible($viewer)->where('u.id', $hidden->id)->exists());
    }

    public function test_restrictions_need_permission_and_link_to_the_report(): void
    {
        $member = $this->completeMember();
        $report = app(ReportService::class)->file($this->completeMember([], 'male'), $member, ReportCategory::cases()[0], 'رفتار نامناسب');

        // Support operators can read reports but not restrict.
        $this->expectsAuthorization(fn () => app(ModerationService::class)->restrict($member, RestrictionType::Messaging, 'دلیل آزمایشی', 1, $this->staff('support_operator')));
        // Moderators cannot restrict staff.
        $this->expectsAuthorization(fn () => app(ModerationService::class)->warn($this->staff('administrator'), 'متن اخطار آزمایشی برای کارکنان', $this->staff('moderator')));

        Livewire::actingAs($this->staff('moderator'))->withQueryParams(['report' => $report->id])->test(UserShow::class, ['user' => $member])
            ->assertSee('گزارش شماره')
            ->set('restrictType', 'hidden')->set('restrictDays', '')->set('restrictReason', 'بررسی گزارش')->call('restrict')
            ->assertSet('noticeTone', 'success');

        $restriction = MemberRestriction::sole();
        $this->assertSame($report->id, $restriction->report_id);
        $this->assertNull($restriction->ends_at, 'Empty duration = until lifted.');

        $this->actingAs($this->staff('support_operator'))->get(route('admin.users.show', $member))->assertOk()->assertSee('بررسی گزارش')->assertDontSee('اعمال محدودیت');
    }

    private function expectsAuthorization(callable $action): void
    {
        try {
            $action();
            $this->fail('Expected an AuthorizationException.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }
}
