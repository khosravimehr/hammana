<?php

namespace Tests\Feature\Accounts;

use App\Models\User;
use App\Modules\Accounts\Enums\LoginOutcome;
use App\Modules\Accounts\Http\Controllers\GoogleAuthController;
use App\Modules\Accounts\Models\SocialAccount;
use App\Modules\Accounts\Services\SocialLoginService;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class GoogleLoginTest extends TestCase
{
    /** The real routes only exist when GOOGLE_CLIENT_ID/SECRET are set; mirror them here. */
    private function enableGoogleRoutes(): void
    {
        config(['zaryab.google.enabled' => true]);
        Route::middleware('web')->group(function () {
            Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirectForLogin'])->middleware('guest')->name('auth.google');
            Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
            Route::middleware(['auth', 'active'])->group(function () {
                Route::get('/account/google/link', [GoogleAuthController::class, 'redirectForLink'])->name('auth.google.link');
                Route::post('/account/google/unlink', [GoogleAuthController::class, 'unlink'])->name('auth.google.unlink');
            });
        });
        app('router')->getRoutes()->refreshNameLookups();
    }

    private function fakeGoogleUser(string $id, string $email = 'person@gmail.com'): void
    {
        $user = (new SocialiteUser)->map(['id' => $id, 'email' => $email, 'name' => 'Person']);
        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('user')->andReturn($user);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_google_is_hidden_when_not_configured(): void
    {
        $this->assertFalse(Route::has('auth.google'));
        $this->get('/login')->assertOk()->assertDontSee('ورود با گوگل');
        $this->actingAs($this->member())->get('/account/security')->assertOk()->assertDontSee('اتصال حساب گوگل');
    }

    public function test_link_login_and_unlink(): void
    {
        $user = $this->member();
        $service = app(SocialLoginService::class);

        $this->assertSame(LoginOutcome::InvalidCredentials, $service->login('google', 'g-1'));

        $service->link($user, 'google', 'g-1', 'person@gmail.com');
        $this->assertSame(LoginOutcome::Success, $service->login('google', 'g-1'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.social_linked', 'subject_id' => $user->id]);

        $service->unlink($user, 'google');
        $this->assertSame(0, SocialAccount::count());
    }

    public function test_a_google_account_links_to_one_user_only(): void
    {
        $service = app(SocialLoginService::class);
        $service->link($this->member(), 'google', 'g-1', null);

        $this->expectExceptionMessage('already_linked_elsewhere');
        $service->link($this->member(), 'google', 'g-1', null);
    }

    public function test_suspended_accounts_cannot_sign_in_with_google(): void
    {
        $user = User_factory_suspended($this);
        app(SocialLoginService::class)->link($user, 'google', 'g-2', null);

        $this->assertSame(LoginOutcome::Suspended, app(SocialLoginService::class)->login('google', 'g-2'));
        $this->assertGuest();
    }

    public function test_callback_signs_in_a_linked_account(): void
    {
        $this->enableGoogleRoutes();
        $user = $this->member();
        app(SocialLoginService::class)->link($user, 'google', 'g-3', 'p@gmail.com');
        $this->fakeGoogleUser('g-3');

        $this->withSession(['oauth.google.intent' => ['action' => 'login']])
            ->get('/auth/google/callback')
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_callback_never_creates_an_account(): void
    {
        $this->enableGoogleRoutes();
        $this->fakeGoogleUser('unknown-google-id');
        $before = User::count();

        $this->withSession(['oauth.google.intent' => ['action' => 'login']])
            ->get('/auth/google/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
        $this->assertSame($before, User::count());
    }

    public function test_callback_links_for_the_signed_in_user(): void
    {
        $this->enableGoogleRoutes();
        $user = $this->member();
        $this->fakeGoogleUser('g-4', 'me@gmail.com');

        $this->actingAs($user)
            ->withSession(['oauth.google.intent' => ['action' => 'link', 'user_id' => $user->id]])
            ->get('/auth/google/callback')
            ->assertRedirect(route('account.security'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider_user_id' => 'g-4']);
        $this->get('/account/security')->assertSee('m***@gmail.com');
    }

    public function test_unlink_requires_the_password(): void
    {
        $this->enableGoogleRoutes();
        $user = $this->member();
        app(SocialLoginService::class)->link($user, 'google', 'g-5', null);

        $this->actingAs($user)->post('/account/google/unlink', ['password' => 'wrong'])->assertSessionHas('error');
        $this->assertSame(1, SocialAccount::count());

        $this->actingAs($user)->post('/account/google/unlink', ['password' => 'password1'])->assertSessionHas('status');
        $this->assertSame(0, SocialAccount::count());
    }
}

function User_factory_suspended(TestCase $test): User
{
    return User::factory()->member()->suspended()->create();
}
