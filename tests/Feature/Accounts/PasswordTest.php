<?php

namespace Tests\Feature\Accounts;

use App\Modules\Accounts\Livewire\AccountSecurity;
use App\Modules\Accounts\Livewire\ForgotPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    public function test_password_reset_by_sms_code(): void
    {
        $user = $this->member(['mobile' => '09121234567']);
        $this->fakeSession($user->id, 'other-device');

        $component = Livewire::test(ForgotPassword::class)
            ->set('mobile', '09121234567')
            ->call('sendCode')
            ->assertSet('step', 2);

        $component->set('code', $this->lastCodeFor('09121234567'))
            ->set('password', 'newSecret99')
            ->set('password_confirmation', 'newSecret99')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('newSecret99', $user->fresh()->password));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count(), 'All sessions must end after a reset.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_reset', 'subject_id' => $user->id]);
        $this->assertStringContainsString('رمز عبور حساب شما تغییر کرد', $this->sms->latestFor('09121234567')['text']);
    }

    public function test_unknown_mobile_gets_the_same_response_but_no_sms(): void
    {
        Livewire::test(ForgotPassword::class)
            ->set('mobile', '09129999999')
            ->call('sendCode')
            ->assertHasNoErrors()
            ->assertSet('step', 2)
            ->assertSee('اگر شماره');

        $this->assertNull($this->sms->latestFor('09129999999'));
    }

    public function test_wrong_code_does_not_change_the_password(): void
    {
        $user = $this->member(['mobile' => '09121234567']);

        Livewire::test(ForgotPassword::class)
            ->set('mobile', '09121234567')->call('sendCode')
            ->set('code', '000000')->set('password', 'newSecret99')->set('password_confirmation', 'newSecret99')
            ->call('resetPassword')
            ->assertHasErrors(['code']);

        $this->assertTrue(Hash::check('password1', $user->fresh()->password));
    }

    public function test_password_confirmation_error_is_shown_in_persian(): void
    {
        Livewire::actingAs($this->member())->test(AccountSecurity::class)
            ->set('current_password', 'password1')
            ->set('password', 'brandNew22')
            ->set('password_confirmation', 'brandNew23')
            ->call('changePassword')
            ->assertHasErrors(['password' => 'confirmed'])
            ->assertSee('رمز عبور و تکرار آن یکسان نیستند.')
            ->assertDontSee('validation.confirmed');
    }

    public function test_change_password_requires_current_password_and_ends_other_sessions(): void
    {
        $user = $this->member();
        $this->fakeSession($user->id, 'other-device');

        Livewire::actingAs($user)->test(AccountSecurity::class)
            ->set('current_password', 'wrong-one1')
            ->set('password', 'brandNew22')->set('password_confirmation', 'brandNew22')
            ->call('changePassword')
            ->assertHasErrors(['current_password']);

        $this->assertTrue(Hash::check('password1', $user->fresh()->password));

        Livewire::actingAs($user)->test(AccountSecurity::class)
            ->set('current_password', 'password1')
            ->set('password', 'brandNew22')->set('password_confirmation', 'brandNew22')
            ->call('changePassword')
            ->assertHasNoErrors()
            ->assertSee('رمز عبور تغییر کرد');

        $this->assertTrue(Hash::check('brandNew22', $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
    }

    public function test_logout_other_sessions(): void
    {
        $user = $this->member();
        $this->fakeSession($user->id, 'phone-session');

        Livewire::actingAs($user)->test(AccountSecurity::class)
            ->set('logout_password', 'password1')
            ->call('logoutOtherSessions')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'phone-session']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.sessions_terminated', 'subject_id' => $user->id]);
    }

    public function test_security_page_renders_for_members_and_staff(): void
    {
        $member = $this->member();
        $staff = $this->staff('moderator');

        $this->actingAs($member)->get('/account/security')->assertOk()->assertSee('نشست‌های فعال')
            ->assertSee('شماره موبایل ورود')->assertSee($member->mobile)->assertDontSee($staff->mobile);
        $this->actingAs($staff)->get('/account/security')->assertOk()
            ->assertSee('شماره موبایل ورود')->assertSee($staff->mobile)->assertDontSee($member->mobile);
    }

    private function fakeSession(int $userId, string $id): void
    {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $userId, 'ip_address' => '10.0.0.5',
            'user_agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/120', 'payload' => '', 'last_activity' => now()->timestamp,
        ]);
    }
}
