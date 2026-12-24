<?php

namespace Tests\Feature\Accounts;

use App\Modules\Accounts\Livewire\Login;
use Livewire\Livewire;
use Tests\TestCase;

class LoginTest extends TestCase
{
    public function test_member_logs_in_with_mobile(): void
    {
        $user = $this->member(['mobile' => '09121234567']);

        Livewire::test(Login::class)
            ->set('login', '۰۹۱۲۱۲۳۴۵۶۷')
            ->set('password', 'password1')
            ->call('authenticate')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'subject_id' => $user->id]);
    }

    public function test_member_logs_in_with_mobile_in_any_format(): void
    {
        $user = $this->member(['mobile' => '09121234567']);

        Livewire::test(Login::class)
            ->set('login', '+98 912 123 4567')
            ->set('password', 'password1')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_legacy_username_is_refused_even_with_correct_password(): void
    {
        $user = $this->member();
        $user->forceFill(['username' => 'legacy_name'])->save();
        Livewire::test(Login::class)->set('login', 'legacy_name')->set('password', 'password1')
            ->call('authenticate')->assertHasErrors('login');
        $this->assertGuest();
        Livewire::test(Login::class)->set('login', $user->mobile)->set('password', 'password1')
            ->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_staff_lands_in_the_admin_panel(): void
    {
        $this->staff('support_operator', ['mobile' => '09121111111']);

        Livewire::test(Login::class)
            ->set('login', '09121111111')->set('password', 'password1')
            ->call('authenticate')
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_wrong_password_and_unknown_user_get_the_same_message(): void
    {
        $this->member(['mobile' => '09121234567']);

        $wrong = Livewire::test(Login::class)->set('login', '09121234567')->set('password', 'nope12345')->call('authenticate');
        $unknown = Livewire::test(Login::class)->set('login', '09121111111')->set('password', 'nope12345')->call('authenticate');

        $this->assertSame($wrong->errors()->first('login'), $unknown->errors()->first('login'));
        $this->assertGuest();
    }

    public function test_login_is_throttled_after_repeated_failures(): void
    {
        $user = $this->member(['mobile' => '09121234567']);
        $max = (int) setting('auth.login_max_attempts');

        for ($i = 0; $i < $max; $i++) {
            Livewire::test(Login::class)->set('login', '+989121234567')->set('password', 'wrong-pass1')->call('authenticate');
        }

        // Even the correct password is refused while locked.
        Livewire::test(Login::class)
            ->set('login', '09121234567')->set('password', 'password1')
            ->call('authenticate')
            ->assertHasErrors(['login']);
        $this->assertGuest();

        $this->travel((int) setting('auth.login_lockout_seconds') + 1)->seconds();

        Livewire::test(Login::class)->set('login', '09121234567')->set('password', 'password1')->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_suspended_account_cannot_log_in(): void
    {
        $this->member(['mobile' => '09121234567', 'status' => 'suspended']);

        Livewire::test(Login::class)
            ->set('login', '09121234567')->set('password', 'password1')
            ->call('authenticate')
            ->assertHasErrors(['login'])
            ->assertSee('تعلیق');

        $this->assertGuest();
    }

    public function test_logout_ends_the_session(): void
    {
        $user = $this->member();

        $this->actingAs($user)->post('/logout')->assertRedirect(route('home'));
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.logout', 'subject_id' => $user->id]);
    }

    public function test_logout_requires_post_with_csrf_route(): void
    {
        $this->actingAs($this->member())->get('/logout')->assertStatus(405);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get('/account/security')->assertRedirect(route('login'));
        $this->get('/admin')->assertRedirect(route('login'));
    }
}
