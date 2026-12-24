<?php

namespace Tests\Feature\Accounts;

use App\Models\User;
use App\Modules\Accounts\Livewire\AccountSecurity;
use App\Modules\Accounts\Livewire\Login;
use App\Modules\Accounts\Services\AccountLifecycleService;
use App\Modules\Accounts\Services\AccountStatusService;
use App\Modules\Introductions\Services\IntroductionService;
use App\Modules\Membership\Enums\LotKind;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Services\MessagingService;
use App\Modules\Wallet\Enums\WalletTxType;
use App\Modules\Wallet\Services\WalletLedger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class AccountLifecycleTest extends TestCase
{
    private function ready(string $gender, array $attributes = []): User
    {
        $user = $this->completeMember($attributes, $gender);
        $this->verifyIdentity($user);
        app(MembershipService::class)->extend($user->id, 60, 'admin', 'test', $user->id);
        app(CreditLedger::class)->grant($user->id, LotKind::Paid, 5, null, 'c:'.$user->id);

        return $user;
    }

    private function login(string $login, string $password = 'password1')
    {
        return Livewire::test(Login::class)->set('login', $login)->set('password', $password)->call('authenticate');
    }

    public function test_member_deactivates_and_signing_in_restores_the_account(): void
    {
        $a = $this->ready('female');
        $b = $this->ready('male');
        $request = app(IntroductionService::class)->send($b, $a)['request'];

        Livewire::actingAs($a)->test(AccountSecurity::class)
            ->set('close_password', 'wrong-pass1')->call('closeAccount')->assertHasErrors('close_password')
            ->set('close_password', 'password1')->call('closeAccount')->assertRedirect(route('login'));

        $this->assertSame('deactivated', $a->fresh()->status->value);
        $this->assertSame('self', $a->fresh()->deactivated_by);
        $this->assertSame('closed', $request->fresh()->status->value, 'Open requests end with the deactivation.');
        $this->assertGuest();

        $this->login($a->mobile)->assertHasNoErrors()->assertRedirect(route('dashboard'));
        $this->assertSame('active', $a->fresh()->status->value);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.restored', 'subject_id' => $a->id]);
    }

    public function test_deletion_waits_for_the_grace_period_and_signing_in_cancels_it(): void
    {
        $user = $this->ready('female');

        Livewire::actingAs($user)->test(AccountSecurity::class)
            ->set('closeMode', 'delete')->set('close_password', 'password1')->call('closeAccount')->assertHasErrors('close_confirm')
            ->set('close_confirm', true)->call('closeAccount')->assertRedirect(route('login'));

        $user->refresh();
        $this->assertTrue($user->deletion_due_at->between(now()->addDays(29), now()->addDays(31)));
        $this->assertStringContainsString('۳۰ روز', $this->sms->latestFor($user->mobile)['text']);

        // Nothing is erased before the due date.
        $this->artisan('accounts:purge-deleted')->assertSuccessful();
        $this->assertNull($user->fresh()->anonymised_at);

        $this->login($user->mobile)->assertRedirect(route('dashboard'));
        $this->assertNull($user->fresh()->deletion_due_at);
        $this->assertStringContainsString('لغو شد', $this->sms->latestFor($user->mobile)['text']);
    }

    public function test_anonymisation_erases_personal_data_and_keeps_ledgers(): void
    {
        $a = $this->ready('female', ['first_name' => 'شیرین']);
        $b = $this->ready('male');
        $request = app(IntroductionService::class)->send($a, $b)['request'];
        app(IntroductionService::class)->accept($request, $b);
        $conversation = Conversation::where('introduction_request_id', $request->id)->firstOrFail();
        app(MessagingService::class)->send($conversation, $a, 'سلام، از آشنایی خوشحالم');
        app(WalletLedger::class)->credit($a->id, 500_000, WalletTxType::Deposit, 'dep:test');
        $mobile = $a->mobile;

        app(AccountLifecycleService::class)->requestDeletion($a, 'password1');
        $this->travel(31)->days();
        $this->artisan('accounts:purge-deleted')->assertSuccessful();

        $a->refresh();
        $this->assertSame('deleted', $a->status->value);
        $this->assertNotNull($a->anonymised_at);
        $this->assertSame('حذف‌شده', $a->last_name);
        $this->assertSame('deleted_'.$a->id, $a->username);
        $this->assertNotSame($mobile, $a->mobile);
        $this->assertFalse($a->isMember());
        $this->assertDatabaseMissing('member_profiles', ['user_id' => $a->id]);
        $this->assertDatabaseMissing('member_answers', ['user_id' => $a->id]);
        $this->assertDatabaseMissing('profile_attribute_values', ['user_id' => $a->id]);

        // The other member keeps the conversation, without the text.
        $this->actingAs($b)->get(route('messages.show', $conversation))->assertOk()
            ->assertDontSee('از آشنایی خوشحالم')->assertSee('پاک شده است');

        // Ledgers and the audit trail stay.
        $this->assertSame(500_000, app(WalletLedger::class)->balance($a->id));
        $this->assertGreaterThan(0, DB::table('credit_transactions')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.anonymised', 'subject_id' => $a->id]);

        // The number is free again; the old credentials no longer work.
        $this->assertFalse(User::where('mobile', $mobile)->exists());
        $this->login($mobile)->assertHasErrors();

        $this->expectException(InvalidArgumentException::class);
        app(AccountStatusService::class)->reactivate($a, $this->staff('super_admin'));
    }

    public function test_suspended_members_and_staff_cannot_close_their_account(): void
    {
        $suspended = $this->member(['status' => 'suspended']);
        $staff = $this->staff('administrator');

        foreach ([$suspended, $staff] as $user) {
            try {
                app(AccountLifecycleService::class)->requestDeletion($user, 'password1');
                $this->fail('Must be refused.');
            } catch (InvalidArgumentException $e) {
                $this->assertSame('not_allowed', $e->getMessage());
            }
        }

        $this->actingAs($staff)->get('/account/security')->assertOk()->assertDontSee('حذف حساب');
    }
}
