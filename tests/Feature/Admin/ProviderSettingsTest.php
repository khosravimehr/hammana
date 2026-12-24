<?php

namespace Tests\Feature\Admin;

use App\Modules\Accounts\Http\Middleware\RequireRecentPassword;
use App\Modules\Admin\Livewire\ProviderSettingsPage;
use App\Support\Settings\ProviderSettings;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class ProviderSettingsTest extends TestCase
{
    public function test_only_super_admin_with_a_recent_password(): void
    {
        $this->actingAs($this->staff('administrator'))->get('/admin/providers')->assertForbidden();

        $super = $this->staff('super_admin');
        $this->actingAs($super)->get('/admin/providers')->assertRedirect(route('password.confirm'));
        $this->actingAs($super)->post('/confirm-password', ['password' => 'wrong-pass1'])->assertSessionHasErrors('password');
        $this->actingAs($super)->post('/confirm-password', ['password' => 'password1'])->assertRedirect('/admin/providers');
        $this->actingAs($super)->get('/admin/providers')->assertOk()->assertSee('سرویس پیامک');
    }

    public function test_secrets_are_encrypted_write_only_and_applied(): void
    {
        $super = $this->staff('super_admin');
        session()->put(RequireRecentPassword::SESSION_KEY, time());

        Livewire::actingAs($super)->test(ProviderSettingsPage::class)
            ->set('secrets.zaryab__sms__kavenegar__api_key', 'kv-secret-123456789')
            ->set('values.zaryab__sms__kavenegar__sender', '10008663')
            ->call('save', 'sms')->assertHasNoErrors()
            ->assertDontSee('kv-secret-123456789');

        $stored = DB::table('provider_settings')->where('key', 'zaryab.sms.kavenegar.api_key')->value('value');
        $this->assertStringNotContainsString('kv-secret', $stored);
        $this->assertStringNotContainsString('kv-secret', DB::table('audit_logs')->where('action', 'providers.updated')->pluck('properties')->implode(' '));

        config(['zaryab.sms.kavenegar.api_key' => null]);
        app(ProviderSettings::class)->apply();
        $this->assertSame('kv-secret-123456789', config('zaryab.sms.kavenegar.api_key'));
        $this->assertSame('10008663', config('zaryab.sms.kavenegar.sender'));

        // Validation: https only, and bad formats are refused.
        Livewire::actingAs($super)->test(ProviderSettingsPage::class)
            ->set('values.zaryab__payments__zarinpal__api_url', 'http://insecure.example')->call('save', 'payments')
            ->assertHasErrors('values.zaryab__payments__zarinpal__api_url');
    }

    public function test_fake_drivers_are_not_offered_in_production(): void
    {
        $providers = app(ProviderSettings::class);
        $this->assertArrayHasKey('fake', $providers->driverOptions('zaryab.sms.driver'));

        $this->app['env'] = 'production';
        $this->assertArrayNotHasKey('fake', $providers->driverOptions('zaryab.sms.driver'));
        $this->expectException(InvalidArgumentException::class);
        $providers->set('zaryab.sms.driver', 'fake', $this->staff('super_admin'));
    }
}
