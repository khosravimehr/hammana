<?php

namespace Tests\Feature\Accounts;

use App\Models\User;
use App\Modules\Accounts\Enums\UserStatus;
use App\Modules\Accounts\Exceptions\MobileAlreadyRegistered;
use App\Modules\Accounts\Livewire\Register;
use App\Modules\Accounts\Models\LegalDocument;
use App\Modules\Accounts\Services\RegistrationService;
use Livewire\Livewire;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    private function details(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'مریم',
            'last_name' => 'احمدی',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ], $overrides);
    }

    public function test_registration_page_renders(): void
    {
        $this->get('/register')->assertOk()->assertSee('ساخت حساب در هم‌مانا')->assertSee('dir="rtl"', false);
    }

    public function test_full_wizard_creates_an_active_verified_member_with_consents(): void
    {
        $component = Livewire::test(Register::class)
            ->set('mobile', '۰۹۱۲ ۱۲۳ ۴۵۶۷')
            ->set('acceptTerms', true)
            ->call('sendCode')
            ->assertHasNoErrors()
            ->assertSet('step', 2)
            ->assertSet('mobile', '09121234567');

        $component->set('code', $this->lastCodeFor('09121234567'))
            ->call('verifyCode')
            ->assertHasNoErrors()
            ->assertSet('step', 3);

        foreach ($this->details() as $key => $value) {
            $component->set($key, $value);
        }
        $component->call('complete')->assertHasNoErrors()->assertRedirect(route('dashboard'));

        $user = User::where('mobile', '09121234567')->firstOrFail();
        $this->assertSame(UserStatus::Active, $user->status);
        $this->assertNotNull($user->mobile_verified_at);
        $this->assertTrue($user->hasRole('member'));
        $this->assertArrayNotHasKey('username', $user->toArray());
        $this->assertAuthenticatedAs($user);

        $accepted = $user->consents()->with('document')->get()->pluck('document.type')->sort()->values()->all();
        $this->assertSame([LegalDocument::PRIVACY, LegalDocument::TERMS], $accepted);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.registered', 'subject_id' => $user->id]);
    }

    public function test_terms_must_be_accepted(): void
    {
        Livewire::test(Register::class)
            ->set('mobile', '09121234567')
            ->set('acceptTerms', false)
            ->call('sendCode')
            ->assertHasErrors(['acceptTerms'])
            ->assertSet('step', 1);

        $this->assertNull($this->sms->latestFor('09121234567'));
    }

    public function test_invalid_mobile_is_rejected(): void
    {
        Livewire::test(Register::class)
            ->set('mobile', '02112345678')
            ->set('acceptTerms', true)
            ->call('sendCode')
            ->assertHasErrors(['mobile']);
    }

    public function test_wrong_code_does_not_advance(): void
    {
        Livewire::test(Register::class)
            ->set('mobile', '09121234567')->set('acceptTerms', true)->call('sendCode')
            ->set('code', '12345x')
            ->call('verifyCode')
            ->assertHasErrors(['code'])
            ->assertSet('step', 2);
    }

    public function test_step_three_cannot_be_reached_without_a_verified_mobile(): void
    {
        $component = Livewire::test(Register::class)
            ->set('mobile', '09121234567');

        foreach ($this->details() as $key => $value) {
            $component->set($key, $value);
        }

        $component->call('complete')->assertHasErrors(['mobile'])->assertSet('step', 1);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_existing_mobile_is_told_to_log_in_only_after_proving_ownership(): void
    {
        $this->member(['mobile' => '09121234567']);

        $component = Livewire::test(Register::class)
            ->set('mobile', '09121234567')->set('acceptTerms', true)
            ->call('sendCode')
            // Same response as for a new number: no enumeration before the code is proven.
            ->assertSet('step', 2)
            ->assertSet('alreadyRegistered', false);

        $component->set('code', $this->lastCodeFor('09121234567'))
            ->call('verifyCode')
            ->assertSet('alreadyRegistered', true)
            ->assertSee('این شماره قبلاً در هم‌مانا ثبت شده است');

        $this->assertSame(1, User::where('mobile', '09121234567')->count());
    }

    public function test_duplicate_mobile_is_rejected_by_the_service_even_after_verification(): void
    {
        $this->member(['mobile' => '09121234567']);

        $this->expectException(MobileAlreadyRegistered::class);
        app(RegistrationService::class)->complete('09121234567', $this->details(), null, null);
    }

    public function test_names_must_be_persian_and_password_strong(): void
    {
        $component = Livewire::test(Register::class)
            ->set('mobile', '09121234567')->set('acceptTerms', true)->call('sendCode');
        $component->set('code', $this->lastCodeFor('09121234567'))->call('verifyCode');

        foreach ($this->details(['first_name' => 'Maryam', 'password' => 'short', 'password_confirmation' => 'short']) as $key => $value) {
            $component->set($key, $value);
        }

        $component->call('complete')->assertHasErrors(['first_name', 'password']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_authenticated_users_are_redirected_away_from_registration(): void
    {
        $this->actingAs($this->member())->get('/register')->assertRedirect(route('dashboard'));
    }
}
