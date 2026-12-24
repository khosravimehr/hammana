<?php

namespace Tests\Feature\Security;

use App\Modules\Accounts\Http\Controllers\GoogleAuthController;
use App\Modules\Accounts\Services\SocialLoginService;
use App\Modules\Identity\Enums\ProviderOutcome;
use App\Modules\Identity\Providers\ZohalClient;
use App\Modules\Identity\Providers\ZohalMobileOwnershipVerifier;
use App\Modules\Identity\Providers\ZohalNationalIdentityVerifier;
use App\Modules\Notifications\Sms\KavenegarSmsGateway;
use App\Modules\Wallet\Gateways\ZarinpalGateway;
use App\Modules\Wallet\Models\PaymentTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Tests\TestCase;

class ProviderBoundaryTest extends TestCase
{
    public function test_identity_transport_errors_are_distinct_from_explicit_negative_answers(): void
    {
        Http::preventStrayRequests();
        $client = new ZohalClient(['base_url' => 'https://identity.test', 'token' => 'fixture', 'paths' => []]);
        $a = new ZohalNationalIdentityVerifier($client);
        $b = new ZohalMobileOwnershipVerifier($client);
        $date = CarbonImmutable::parse('1991-04-20');
        $names = ['first_name' => 'نام', 'last_name' => 'آزمایشی'];
        $answer = fn ($data) => ['result' => 1, 'response_body' => ['data' => $data]];
        Http::fakeSequence()
            ->push($answer($names))->push($answer(['matched' => true]))
            ->push($answer(['matched' => false]))->push($answer(['matched' => false]))
            ->push($answer($names + ['matched' => 'false']))->push($answer(['matched' => true]), 400)
            ->push(['result' => '1invalid', 'response_body' => ['data' => $names]])->push([], 429);
        $this->assertSame(ProviderOutcome::Match, $a->verify('fixture', $date)->outcome);
        $this->assertSame(ProviderOutcome::Match, $b->verify('fixture', 'mobile')->outcome);
        $this->assertSame(ProviderOutcome::NotFound, $a->verify('fixture', $date)->outcome);
        $this->assertSame(ProviderOutcome::Mismatch, $b->verify('fixture', 'mobile')->outcome);
        for ($i = 0; $i < 2; $i++) {
            $this->assertSame(ProviderOutcome::Error, $a->verify('fixture', $date)->outcome);
            $this->assertSame(ProviderOutcome::Error, $b->verify('fixture', 'mobile')->outcome);
        }
    }

    public function test_malformed_sms_acknowledgement_is_not_success(): void
    {
        Http::fakeSequence()->push('invalid')->push(['return' => ['status' => 200], 'entries' => [['messageid' => 5]]]);
        $sms = new KavenegarSmsGateway('fixture', null, 'https://sms.test', []);
        $this->assertTrue($sms->send('mobile', 'sample')->retryable);
        $this->assertTrue($sms->send('mobile', 'sample')->successful);
    }

    public function test_payment_requires_valid_http_and_reference_and_preserves_reconciliation(): void
    {
        $gateway = new ZarinpalGateway(['merchant_id' => 'fixture', 'api_url' => 'https://bank.test', 'timeout' => 5]);
        $payment = (new PaymentTransaction)->forceFill(['amount_rial' => 80000, 'authority' => 'fixture']);
        $paid = ['data' => ['code' => 101, 'ref_id' => 42, 'card_pan' => 'unmasked']];
        Http::fakeSequence()->push($paid, 400)->push('invalid')->push(['data' => ['code' => 100]])
            ->push(['data' => ['code' => '100invalid', 'ref_id' => 12]])->push($paid);
        for ($i = 0; $i < 4; $i++) {
            $this->assertSame('unknown', $gateway->verify($payment, [])->status);
        }
        $result = $gateway->verify($payment, []);
        $this->assertSame('paid', $result->status);
        $this->assertSame('42', $result->reference);
        $this->assertNull($result->cardMask);
    }

    public function test_google_callback_requires_session_intent_and_provider_identifier(): void
    {
        $controller = app(GoogleAuthController::class);
        $request = request();
        $request->setLaravelSession(session()->driver());
        Socialite::shouldReceive('driver')->once()->with('google')->andReturnSelf();
        Socialite::shouldReceive('user')->once()->andReturn(new \Laravel\Socialite\Two\User);
        $this->assertSame(route('login'), $controller->callback($request, app(SocialLoginService::class))->getTargetUrl());
        $request->session()->put('oauth.google.intent', ['action' => 'login']);
        $this->assertSame(route('login'), $controller->callback($request, app(SocialLoginService::class))->getTargetUrl());
        $this->assertGuest();
    }
}
