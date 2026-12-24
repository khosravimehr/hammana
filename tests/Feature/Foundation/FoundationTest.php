<?php

namespace Tests\Feature\Foundation;

use App\Modules\Notifications\Contracts\SmsGateway;
use App\Modules\Notifications\Services\SmsService;
use App\Modules\Notifications\Sms\KavenegarSmsGateway;
use App\Support\Audit\AuditLog;
use App\Support\Audit\AuditLogger;
use App\Support\Settings\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    public function test_public_pages_render_in_persian_rtl_with_security_headers(): void
    {
        foreach (['/', '/login', '/register', '/forgot-password', '/terms', '/privacy'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('هم‌مانا')
                ->assertDontSee('زریاب')
                ->assertSee('<html lang="fa" dir="rtl">', false)
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
        }
    }

    public function test_legacy_copy_displays_the_new_brand_without_changing_links(): void
    {
        $this->assertSame('هم‌مانا hammana https://zaryab.example', branded_text('زریاب Zaryab https://zaryab.example'));
    }

    public function test_dev_sms_outbox_is_not_available_outside_local(): void
    {
        $this->get('/_dev/sms')->assertNotFound();
    }

    public function test_authenticated_pages_are_not_cacheable(): void
    {
        $response = $this->actingAs($this->member())->get('/dashboard')->assertOk();

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_home_headline_uses_the_escaped_site_slogan(): void
    {
        $slogan = 'انتخاب آگاهانه & شناخت بهتر';
        app(Settings::class)->set('site.tagline', $slogan);
        $this->get('/')->assertOk()->assertSee('>'.e($slogan).'</h1>', false);
    }

    public function test_settings_defaults_overrides_and_validation(): void
    {
        $settings = app(Settings::class);

        $this->assertSame(180, $settings->get('otp.ttl_seconds'));

        $settings->set('otp.ttl_seconds', '240');
        $this->assertSame(240, $settings->get('otp.ttl_seconds'));
        $this->assertSame(240, setting('otp.ttl_seconds'));

        $this->expectException(InvalidArgumentException::class);
        $settings->set('otp.ttl_seconds', 5);
    }

    public function test_unknown_settings_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        setting('does.not.exist');
    }

    public function test_audit_log_redacts_secrets_and_is_append_only(): void
    {
        $log = app(AuditLogger::class)->log('test.event', null, [
            'password' => 'secret', 'national_id' => '0499370899', 'code' => '123456', 'error_code' => 'E42', 'nested' => ['api_key' => 'k'],
        ]);

        $this->assertSame('[redacted]', $log->properties['password']);
        $this->assertSame('[redacted]', $log->properties['national_id']);
        $this->assertSame('[redacted]', $log->properties['code']);
        $this->assertSame('E42', $log->properties['error_code']);
        $this->assertSame('[redacted]', $log->properties['nested']['api_key']);

        try {
            $log->update(['action' => 'tampered']);
            $this->fail('Model must refuse updates.');
        } catch (LogicException) {
        }

        if (DB::getDriverName() === 'mysql') {
            try {
                DB::table('audit_logs')->where('id', $log->id)->update(['action' => 'tampered']);
                $this->fail('Trigger must refuse updates.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
            try {
                DB::table('audit_logs')->where('id', $log->id)->delete();
                $this->fail('Trigger must refuse deletes.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }

        $this->assertSame('test.event', AuditLog::find($log->id)->action);
    }

    public function test_fake_sms_driver_is_refused_in_production(): void
    {
        $this->app->forgetInstance(SmsGateway::class);
        $this->app->detectEnvironment(fn () => 'production');
        config(['zaryab.sms.driver' => 'fake']);

        try {
            $this->app->make(SmsGateway::class);
            $this->fail('Fake SMS driver must be refused in production.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('fake SMS driver', $e->getMessage());
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }

    public function test_kavenegar_adapter_uses_lookup_templates_and_maps_errors(): void
    {
        Http::fake([
            'api.kavenegar.com/v1/KEY/verify/lookup.json' => Http::response(['return' => ['status' => 200, 'message' => 'تایید شد'], 'entries' => [['messageid' => 8792]]]),
            'api.kavenegar.com/v1/KEY/sms/send.json' => Http::sequence()
                ->push(['return' => ['status' => 418, 'message' => 'اعتبار کافی نیست']], 200)
                ->push(['return' => ['status' => 411, 'message' => 'گیرنده نامعتبر']], 200)
                ->push('', 502),
        ]);

        $gateway = new KavenegarSmsGateway('KEY', '10004346', 'https://api.kavenegar.com/v1', ['otp_registration' => 'zaryab-otp']);

        $ok = $gateway->sendTemplate('09121234567', 'otp_registration', ['482913'], 'fallback');
        $this->assertTrue($ok->successful);
        $this->assertSame('8792', $ok->providerMessageId);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/verify/lookup.json')
            && $r['receptor'] === '09121234567' && $r['template'] === 'zaryab-otp' && $r['token'] === '482913');

        $this->assertTrue($gateway->send('09121234567', 'سلام')->retryable);   // 418: retryable
        $permanent = $gateway->send('09121234567', 'سلام');
        $this->assertFalse($permanent->successful);
        $this->assertFalse($permanent->retryable);                               // 411: permanent
        $this->assertTrue($gateway->send('09121234567', 'سلام')->retryable);   // 502: retryable
    }

    public function test_failed_sms_is_recorded(): void
    {
        Http::fake(['*' => Http::response(['return' => ['status' => 411]], 200)]);
        $this->app->instance(SmsGateway::class, new KavenegarSmsGateway('KEY', null, 'https://api.kavenegar.com/v1', []));

        $message = app(SmsService::class)->sendTemplate('09121234567', 'account_suspended');

        $this->assertSame('failed', $message->fresh()->status);
        $this->assertSame('kavenegar_411', $message->fresh()->error_code);
        $this->assertNotNull($message->fresh()->body, 'Non-sensitive templates keep their text for support.');
    }
}
