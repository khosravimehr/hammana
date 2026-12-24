<?php

namespace Tests\Feature\Introductions;

use App\Models\User;
use App\Modules\Accounts\Services\AccountStatusService;
use App\Modules\Introductions\Enums\IntroductionStatus;
use App\Modules\Introductions\Exceptions\IntroductionRefused;
use App\Modules\Introductions\Livewire\RequestsDashboard;
use App\Modules\Introductions\Models\IntroductionRequest;
use App\Modules\Introductions\Services\IntroductionService;
use App\Modules\Matching\Livewire\MemberProfileView;
use App\Modules\Members\Models\ProfilePhoto;
use App\Modules\Members\Services\RelationshipService;
use App\Modules\Membership\Enums\LotKind;
use App\Modules\Membership\Models\CreditTransaction;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Membership\Services\MembershipService;
use App\Support\Settings\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class IntroductionTest extends TestCase
{
    private function ready(string $gender, int $credits = 3, array $attributes = []): User
    {
        $user = $this->completeMember($attributes, $gender);
        $this->verifyIdentity($user);
        app(MembershipService::class)->extend($user->id, 60, 'admin', 'test', $user->id);
        if ($credits > 0) {
            app(CreditLedger::class)->grant($user->id, LotKind::Trial, $credits, now()->addDays(30), 'trial:'.$user->id);
        }

        return $user;
    }

    private function svc(): IntroductionService
    {
        return app(IntroductionService::class);
    }

    private function credits(User $u): int
    {
        return app(CreditLedger::class)->available($u->id);
    }

    private function refused(callable $fn, string $reason): void
    {
        try {
            $fn();
            $this->fail("Expected refusal [{$reason}].");
        } catch (IntroductionRefused $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    public function test_sending_charges_one_credit_and_notifies(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');

        $request = $this->svc()->send($a, $b)['request'];

        $this->assertSame(IntroductionStatus::Pending, $request->status);
        $this->assertSame(2, $this->credits($a));
        $this->assertSame(3, $this->credits($b));
        $this->assertTrue($request->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()));
        $this->assertSame("intro:{$request->id}:send", CreditTransaction::find($request->sender_credit_tx_id)->idempotency_key);
        $this->assertSame(1, $request->history()->count());
        $this->assertSame('received', $b->notifications()->first()->data['event']);
        $this->assertNotNull($this->sms->latestFor($b->mobile));
    }

    public function test_send_gates(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');

        // Identity not verified
        $unverified = $this->completeMember(gender: 'female');
        app(CreditLedger::class)->grant($unverified->id, LotKind::Trial, 3, null, 'x');
        $this->refused(fn () => $this->svc()->send($unverified, $b), 'identity');

        // No credit
        $broke = $this->ready('female', credits: 0);
        $this->refused(fn () => $this->svc()->send($broke, $b), 'no_credit');

        // Same gender / self / blocked
        $this->refused(fn () => $this->svc()->send($a, $this->ready('female')), 'not_eligible');
        $this->refused(fn () => $this->svc()->send($a, $a), 'not_eligible');
        $blocked = $this->ready('male');
        app(RelationshipService::class)->block($blocked, $a->id);
        $this->refused(fn () => $this->svc()->send($a, $blocked), 'not_eligible');

        // Duplicate active request
        $this->svc()->send($a, $b);
        $this->refused(fn () => $this->svc()->send($a, $b), 'active_exists');
        $this->assertSame(1, IntroductionRequest::count());
    }

    public function test_database_rejects_a_second_active_request_and_a_repeated_ledger_key(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');
        $request = $this->svc()->send($a, $b)['request'];

        // A racing insert for the same pair, in either direction, violates the unique key.
        try {
            DB::table('introduction_requests')->insert([
                'sender_id' => $b->id, 'recipient_id' => $a->id, 'status' => 'pending',
                'active_pair_key' => $request->active_pair_key, 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->fail('Duplicate active pair was stored.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, IntroductionRequest::count());
        }

        // A racing ledger write with an existing idempotency key fails too.
        $debit = CreditTransaction::find($request->sender_credit_tx_id);
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('credit_transactions')->insert([
            'credit_account_id' => $debit->credit_account_id, 'type' => 'debit', 'amount' => -1, 'balance_after' => 0,
            'idempotency_key' => $debit->idempotency_key, 'created_at' => now(),
        ]);
    }

    public function test_configurable_limits(): void
    {
        app(Settings::class)->set('introductions.max_pending_outgoing', 2);
        $a = $this->ready('female', credits: 10);
        [$m1, $m2, $m3] = [$this->ready('male'), $this->ready('male'), $this->ready('male')];

        $this->svc()->send($a, $m1);
        $this->svc()->send($a, $m2);
        $this->refused(fn () => $this->svc()->send($a, $m3), 'pending_limit');

        app(Settings::class)->set('introductions.max_pending_outgoing', 20);
        app(Settings::class)->set('introductions.max_daily_outgoing', 2);
        $this->refused(fn () => $this->svc()->send($a, $m3), 'daily_limit');

        $this->travel(25)->hours();
        app(Settings::class)->set('introductions.max_weekly_outgoing', 2);
        $this->refused(fn () => $this->svc()->send($a, $m3), 'weekly_limit');
    }

    public function test_accepting_charges_the_recipient(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');
        $request = $this->svc()->send($a, $b)['request'];

        $this->refused(fn () => $this->svc()->accept($request, $a), 'not_allowed');
        $accepted = $this->svc()->accept($request, $b);

        $this->assertSame(IntroductionStatus::Accepted, $accepted->status);
        $this->assertSame(2, $this->credits($a));
        $this->assertSame(2, $this->credits($b));
        $this->assertSame('accepted', $a->notifications()->latest('created_at')->first()->data['event']);

        // Accepting again neither changes state nor charges twice.
        $this->refused(fn () => $this->svc()->accept($accepted, $b), 'not_pending');
        $this->assertSame(1, CreditTransaction::where('idempotency_key', "intro:{$request->id}:accept")->count());
    }

    public function test_acceptance_without_credit_does_not_complete(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male', credits: 0);
        $request = $this->svc()->send($a, $b)['request'];

        try {
            $this->svc()->accept($request, $b);
            $this->fail('Accepted without credit.');
        } catch (IntroductionRefused $e) {
            $this->assertSame('no_credit_accept', $e->reason);
            $this->assertStringContainsString('اعتبار من', $e->userMessage());
        }

        $this->assertSame(IntroductionStatus::Pending, $request->fresh()->status);
    }

    public function test_rejection_refund_is_configurable_and_starts_a_cooldown(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');

        $this->svc()->reject($this->svc()->send($a, $b)['request'], $b);
        $this->assertSame(2, $this->credits($a), 'No refund on rejection by default.');
        $this->assertSame('rejected', $a->notifications()->latest('created_at')->first()->data['event']);

        $this->refused(fn () => $this->svc()->send($a, $b), 'cooldown');
        // The cooldown applies to the rejected direction only.
        $this->svc()->send($b, $a);

        $c = $this->ready('male');
        app(Settings::class)->set('introductions.refund_on_reject', true);
        $this->svc()->reject($this->svc()->send($a, $c)['request'], $c);
        $this->assertSame(2, $this->credits($a), 'Refunded when the setting is on.');

        // After the cooldown, sending to the member who rejected is possible again.
        $this->travel(31)->days();
        app(CreditLedger::class)->grant($a->id, LotKind::Paid, 1, null, 'paid:a');
        $this->assertNotSame('cooldown', $this->svc()->sendBlocker($a, $b)?->reason);
    }

    public function test_cancel_refunds_and_only_the_sender_may_cancel(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');
        $request = $this->svc()->send($a, $b)['request'];

        $this->refused(fn () => $this->svc()->cancel($request, $b), 'not_allowed');
        $this->svc()->cancel($request, $a);

        $this->assertSame(IntroductionStatus::Cancelled, $request->fresh()->status);
        $this->assertSame(3, $this->credits($a));
        $this->assertNull($request->fresh()->active_pair_key);
        // A new request is possible again.
        $this->svc()->send($a, $b);
    }

    public function test_expiry_refunds_exactly_once(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');
        $request = $this->svc()->send($a, $b)['request'];

        $this->travel(8)->days();
        $this->artisan('introductions:expire')->assertSuccessful();
        $this->artisan('introductions:expire')->assertSuccessful();

        $this->assertSame(IntroductionStatus::Expired, $request->fresh()->status);
        $this->assertSame(1, CreditTransaction::where('idempotency_key', "intro:{$request->id}:refund")->count());
        $this->assertSame(3, $this->credits($a));
        $this->assertSame('expired', $a->notifications()->latest('created_at')->first()->data['event']);
    }

    public function test_accepting_an_overdue_request_expires_it(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');
        $request = $this->svc()->send($a, $b)['request'];

        $this->travel(8)->days();
        $this->refused(fn () => $this->svc()->accept($request, $b), 'expired');
        $this->assertSame(IntroductionStatus::Expired, $request->fresh()->status);
        $this->assertSame(3, $this->credits($b));
    }

    public function test_mutual_requests_become_one_accepted_introduction(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');
        $first = $this->svc()->send($a, $b)['request'];

        $result = $this->svc()->send($b, $a);

        $this->assertTrue($result['mutual']);
        $this->assertTrue($result['request']->is($first));
        $this->assertSame(1, IntroductionRequest::count());
        $this->assertSame(IntroductionStatus::Accepted, $first->fresh()->status);
        $this->assertTrue($first->fresh()->mutual);
        $this->assertSame(2, $this->credits($a), 'A paid only for sending.');
        $this->assertSame(2, $this->credits($b), 'B paid once, as an acceptance.');
    }

    public function test_withdrawing_ends_an_introduction_without_refund(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');
        $request = $this->svc()->accept($this->svc()->send($a, $b)['request'], $b);

        $this->refused(fn () => $this->svc()->cancel($request, $a), 'not_pending');
        $this->refused(fn () => $this->svc()->reject($request, $b), 'not_pending');
        $this->refused(fn () => $this->svc()->send($a, $b), 'active_exists');

        $this->svc()->withdraw($request, $b);
        $this->assertSame(IntroductionStatus::Withdrawn, $request->fresh()->status);
        $this->assertSame(2, $this->credits($a));
        $this->assertSame(2, $this->credits($b));
        $this->assertSame(['pending', 'accepted', 'withdrawn'], $request->history()->get()->map(fn ($h) => $h->to_status->value)->all());
    }

    public function test_blocking_and_suspension_close_active_requests(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');
        $c = $this->ready('male');
        $pending = $this->svc()->send($a, $b)['request'];
        $accepted = $this->svc()->accept($this->svc()->send($a, $c)['request'], $c);

        // The recipient blocks: the sender gets the credit back.
        app(RelationshipService::class)->block($b, $a->id);
        $this->assertSame(IntroductionStatus::Closed, $pending->fresh()->status);
        $this->assertSame(2, $this->credits($a));

        app(AccountStatusService::class)->suspend($c, 'نقض قوانین سامانه', $this->staff('administrator'));
        $this->assertSame(IntroductionStatus::Closed, $accepted->fresh()->status);
        $this->assertNull($accepted->fresh()->active_pair_key);
    }

    public function test_after_introduction_photos_become_visible_once_accepted(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');
        $photo = ProfilePhoto::create(['user_id' => $b->id, 'disk' => 'photos', 'path' => 'p.jpg', 'thumb_path' => 'p_t.jpg', 'width' => 400, 'height' => 400, 'size_bytes' => 1, 'status' => 'approved']);
        $b->profile->forceFill(['photo_visibility' => 'after_introduction'])->save();

        $this->assertFalse($a->can('view', $photo));
        $this->svc()->accept($this->svc()->send($a, $b)['request'], $b);
        $this->assertTrue($a->fresh()->can('view', $photo));
    }

    public function test_member_flows_through_the_ui(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male', attributes: ['first_name' => 'کاوه']);

        Livewire::actingAs($a)->test(MemberProfileView::class, ['profile' => $b->profile])
            ->assertSee('ارسال درخواست آشنایی')
            ->call('sendRequest')
            ->assertSet('noticeTone', 'success')
            ->assertSee('در انتظار پاسخ');

        $request = IntroductionRequest::sole();
        $this->actingAs($b)->get('/requests')->assertOk()->assertSee('پذیرش (۱ اعتبار)');

        // IDOR: an unrelated member cannot act on the request.
        Livewire::actingAs($this->ready('female'))->test(RequestsDashboard::class)->call('accept', $request->id)->assertNotFound();

        Livewire::actingAs($b)->test(RequestsDashboard::class)->call('accept', $request->id)->assertSet('noticeTone', 'success');
        $this->assertSame(IntroductionStatus::Accepted, $request->fresh()->status);
        $this->actingAs($a)->get('/requests?tab=accepted')->assertOk()->assertSee('کاوه');
        $this->actingAs($a)->get('/credits')->assertOk()->assertSee('درخواست آشنایی');
    }

    public function test_profile_page_explains_why_sending_is_not_possible(): void
    {
        $a = $this->completeMember(gender: 'female');   // not verified
        $b = $this->ready('male');

        $this->actingAs($a)->get('/members/'.$b->profile->public_id)
            ->assertOk()->assertSee('هر دو مرحله احراز هویت')->assertDontSee('ارسال درخواست آشنایی</button>', false);
    }

    public function test_admin_can_review_and_close(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');
        $request = $this->svc()->send($a, $b)['request'];

        $this->actingAs($this->staff('moderator'))->get('/admin/introductions')->assertOk();
        $this->actingAs($this->member())->get('/admin/introductions')->assertForbidden();

        $this->expectException(AuthorizationException::class);
        try {
            $this->svc()->adminClose($request, $this->staff('administrator'), 'درخواست تکراری به‌اشتباه');
            $this->assertSame(IntroductionStatus::Closed, $request->fresh()->status);
            $this->assertSame(3, $this->credits($a), 'Closing a pending request refunds the sender.');
            $this->assertDatabaseHas('audit_logs', ['action' => 'introduction.closed']);
        } finally {
            $this->svc()->adminClose($request, $this->staff('moderator'), 'بدون مجوز');
        }
    }
}
