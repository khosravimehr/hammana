<?php

namespace Tests\Feature\Accounts;

use App\Models\User;
use App\Modules\Accounts\Livewire\Login;
use App\Modules\Accounts\Support\SessionExpiry;
use App\Modules\Questionnaires\Models\MemberAnswer;
use App\Modules\Questionnaires\Models\Questionnaire;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Sessions as a real browser sees them: the database session driver, an encrypted session
 * cookie, CSRF checks switched on, and no session or guard state carried in memory from one
 * request to the next (each request starts like a new PHP process).
 */
class SessionLifecycleTest extends TestCase
{
    private string $sessionId;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database', 'session.lifetime' => 120]);
        // Laravel skips CSRF checks while running tests; these tests need them on.
        $this->app['env'] = 'local';
        $this->freshRequestState();
    }

    private function freshRequestState(): void
    {
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        // The redirector keeps the session it was created with (flash messages go there).
        $this->app->forgetInstance('redirect');
        Facade::clearResolvedInstance('redirect');
        Auth::forgetGuards();
        Cookie::flushQueuedCookies();
    }

    /** Signs in the way the login form does and gives the "browser" the session cookie. */
    private function signIn(User $user): void
    {
        $store = $this->app['session']->driver();
        $store->start();
        Auth::guard('web')->login($user);
        $this->assertTrue(Cookie::hasQueued(SessionExpiry::MARKER), 'Signing in marks the browser as signed in.');
        $store->save();
        $this->sessionId = $store->getId();
        $this->token = $store->token();
        $this->freshRequestState();

        $this->withCookie(config('session.cookie'), $this->sessionId)->withCookie(SessionExpiry::MARKER, '1');
    }

    private function visit(string $uri): TestResponse
    {
        $this->freshRequestState();

        return $this->get($uri);
    }

    private function submit(string $uri, array $data = [], ?string $token = null, ?string $from = null): TestResponse
    {
        $this->freshRequestState();

        return $this->withHeaders($from ? ['Referer' => $from] : [])->post($uri, $data + ['_token' => $token ?? $this->token]);
    }

    /** A Livewire round trip exactly as livewire.js sends it. */
    private function livewire(string $snapshot, array $updates): TestResponse
    {
        $this->freshRequestState();

        return $this->withCredentials()->withHeaders(['X-Livewire' => '1'])->postJson('/livewire/update', [
            '_token' => $this->token,
            'components' => [['snapshot' => $snapshot, 'updates' => $updates, 'calls' => []]],
        ]);
    }

    private function snapshotOf(string $html, string $component): string
    {
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $m);
        foreach ($m[1] as $raw) {
            $json = html_entity_decode($raw, ENT_QUOTES);
            if ((json_decode($json, true)['memo']['name'] ?? null) === $component) {
                return $json;
            }
        }
        $this->fail("No {$component} component on the page.");
    }

    private function sessionRow(): ?object
    {
        return DB::table('sessions')->where('id', $this->sessionId)->first();
    }

    private function answer(User $user): ?string
    {
        return MemberAnswer::where('user_id', $user->id)->whereHas('question', fn ($q) => $q->where('key', 'lifestyle.chronotype'))->first()?->payload['self'];
    }

    public function test_session_settings_come_from_the_environment_with_safe_values(): void
    {
        $this->assertSame(120, config('session.lifetime'));
        $this->assertFalse((bool) config('session.expire_on_close'));
        $this->assertTrue((bool) config('session.encrypt'));
        $this->assertTrue((bool) config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
        $this->assertNull(config('session.domain'), 'The cookie is not shared with other domains.');
    }

    public function test_an_active_member_moves_between_pages_and_activity_keeps_the_session_alive(): void
    {
        $member = $this->member();
        $this->signIn($member);

        // Five hours of activity, a request every 100 minutes: far past the 120-minute
        // lifetime in total, but never 120 minutes without a request.
        foreach (range(1, 3) as $round) {
            $this->travel(100)->minutes();
            foreach ([route('dashboard'), route('questionnaires.index'), route('profile.edit')] as $page) {
                $this->visit($page)->assertOk();
            }
            $this->assertSame(now()->getTimestamp(), (int) $this->sessionRow()->last_activity, 'Each request refreshes the session.');
        }

        // The same session the whole time: normal requests never regenerate or replace it.
        $this->assertSame([$this->sessionId], DB::table('sessions')->where('user_id', $member->id)->pluck('id')->all());
    }

    public function test_livewire_interactions_keep_the_session_and_save_questionnaire_answers(): void
    {
        $member = $this->member();
        $lifestyle = Questionnaire::where('key', 'domain.lifestyle')->firstOrFail();
        $this->signIn($member);

        $snapshot = $this->snapshotOf($this->visit(route('questionnaires.show', $lifestyle))->assertOk()->getContent(), 'questionnaires.form');

        $this->travel(100)->minutes();
        $response = $this->livewire($snapshot, ['answers.lifestyle__chronotype.self' => 'night'])->assertOk();
        $this->assertSame('night', $this->answer($member));

        $this->travel(100)->minutes();
        $this->livewire($response->json('components.0.snapshot'), ['answers.lifestyle__chronotype.self' => 'morning'])->assertOk();
        $this->assertSame('morning', $this->answer($member));

        $this->assertNotNull($this->sessionRow());
        $this->assertSame((string) $member->id, (string) $this->sessionRow()->user_id);
    }

    public function test_the_activity_heartbeat_extends_the_session_while_the_member_types(): void
    {
        $this->signIn($this->member());

        // Typing into a field that is only sent on "save": no page request, only the heartbeat.
        $this->travel(100)->minutes();
        $this->freshRequestState();
        $this->withCredentials()->withHeaders(['X-CSRF-TOKEN' => $this->token])->postJson(route('session.ping'))->assertNoContent();

        $this->travel(100)->minutes();
        $this->visit(route('dashboard'))->assertOk();
    }

    public function test_an_idle_session_expires_and_the_member_returns_to_their_page_after_signing_in(): void
    {
        $member = $this->member();
        $this->storeAnswer($member, 'lifestyle.chronotype', 'night');
        $this->signIn($member);

        $this->travel(121)->minutes();
        $this->visit(route('questionnaires.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('warning', SessionExpiry::EXPIRED)
            ->assertCookieExpired(SessionExpiry::MARKER);
        $this->assertSame(route('questionnaires.index'), session('url.intended'));

        // The login page explains what happened, in Persian, with no error page.
        $this->get(route('login'))->assertOk()->assertSee('نشست شما به دلیل مدتی عدم فعالیت به پایان رسید')->assertSee('data-session-expired', false);

        Livewire::test(Login::class)->set('login', $member->mobile)->set('password', 'password1')
            ->call('authenticate')->assertRedirect(route('questionnaires.index'));
        $this->assertSame('night', $this->answer($member), 'Saved answers are untouched by the expiry.');
    }

    public function test_a_first_visit_to_a_members_page_is_not_called_an_expired_session(): void
    {
        $this->visit(route('dashboard'))->assertRedirect(route('login'))->assertSessionMissing('warning');
    }

    public function test_an_expired_livewire_request_gets_a_small_json_answer_instead_of_an_error_page(): void
    {
        $member = $this->member();
        $lifestyle = Questionnaire::where('key', 'domain.lifestyle')->firstOrFail();
        $this->signIn($member);
        $snapshot = $this->snapshotOf($this->visit(route('questionnaires.show', $lifestyle))->getContent(), 'questionnaires.form');

        $this->travel(121)->minutes();
        $this->livewire($snapshot, ['answers.lifestyle__chronotype.self' => 'night'])
            ->assertStatus(419)
            ->assertJson(['session_expired' => true, 'message' => SessionExpiry::EXPIRED])
            ->assertHeader('Content-Type', 'application/json');

        // Nothing was written for a signed-out request; the page keeps the typed text and reloads.
        $this->assertNull($this->answer($member));
    }

    public function test_an_expired_form_submission_goes_to_login_and_back_instead_of_a_419_page(): void
    {
        $this->signIn($this->member());
        $this->travel(121)->minutes();

        // A link from another site is never used as the way back.
        $this->submit(route('legal.accept'), [], null, 'https://evil.example/phish')->assertRedirect(route('login'));
        $this->assertNull(session('url.intended'));

        $this->submit(route('legal.accept'), [], null, route('questionnaires.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('warning', SessionExpiry::EXPIRED);
        $this->assertSame(route('questionnaires.index'), session('url.intended'));

        // Signing out of an already-ended session simply lands on the home page.
        $this->submit(route('logout'))->assertRedirect(route('home'));
    }

    public function test_a_stale_form_token_while_signed_in_goes_back_with_the_input_kept_but_never_secrets(): void
    {
        $this->signIn($this->member());

        $this->submit(route('password.confirm.store'), ['password' => 'password1', 'note' => 'متن'], 'stale-token', route('password.confirm'))
            ->assertRedirect(route('password.confirm'))
            ->assertSessionHas('error', SessionExpiry::STALE)
            ->assertSessionHas('_old_input.note', 'متن')
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input._token');
        $this->assertNotNull($this->sessionRow()?->user_id, 'Still signed in.');
    }

    public function test_csrf_protection_stays_on_and_logout_ends_the_session(): void
    {
        $member = $this->member();
        $this->signIn($member);

        // Without a valid token nothing happens: the member is not signed out.
        $this->submit(route('logout'), [], 'forged')->assertRedirect();
        $this->assertSame((string) $member->id, (string) $this->sessionRow()?->user_id);
        $this->freshRequestState();
        $this->withCredentials()->postJson(route('session.ping'))->assertStatus(419);

        // With it, the session is destroyed and a new CSRF token is issued.
        $this->submit(route('logout'))->assertRedirect(route('home'))->assertCookieExpired(SessionExpiry::MARKER);
        $this->assertNull($this->sessionRow());
        $this->assertNotSame($this->token, $this->app['session.store']->token());
        $this->visit(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_signing_in_replaces_the_session_id_against_fixation(): void
    {
        $member = $this->member();
        $store = $this->app['session.store'];
        $store->setId(str_repeat('a', 40));
        $store->start();
        $before = $store->getId();

        Livewire::test(Login::class)->set('login', $member->mobile)->set('password', 'password1')->call('authenticate')->assertRedirect();

        $this->assertNotSame($before, $this->app['session.store']->getId());
        $this->assertTrue(Cookie::hasQueued(SessionExpiry::MARKER));
    }
}
