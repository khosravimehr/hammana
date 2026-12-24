<?php

namespace App\Modules\Notifications;

use App\Modules\Notifications\Contracts\SmsGateway;
use App\Modules\Notifications\Livewire\NotificationCenter;
use App\Modules\Notifications\Sms\FakeSmsGateway;
use App\Modules\Notifications\Sms\KavenegarSmsGateway;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use RuntimeException;

class NotificationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SmsGateway::class, function ($app) {
            $driver = config('zaryab.sms.driver');

            if ($driver === 'fake' && $app->environment('production')) {
                throw new RuntimeException('The fake SMS driver cannot be used in production. Set SMS_DRIVER.');
            }

            return match ($driver) {
                'fake' => new FakeSmsGateway(config('zaryab.sms.fake.outbox'), (int) config('zaryab.sms.fake.keep')),
                'kavenegar' => new KavenegarSmsGateway(
                    (string) (config('zaryab.sms.kavenegar.api_key') ?: throw new RuntimeException('KAVENEGAR_API_KEY is not configured.')),
                    config('zaryab.sms.kavenegar.sender'),
                    config('zaryab.sms.kavenegar.base_url'),
                    config('zaryab.sms.kavenegar.templates', []),
                    (int) config('zaryab.sms.kavenegar.timeout', 10),
                ),
                default => throw new RuntimeException("Unknown SMS driver [{$driver}]."),
            };
        });
    }

    public function boot(): void
    {
        Livewire::component('notifications.center', NotificationCenter::class);
        Route::middleware(['web', 'auth', 'active'])->get('/notifications', NotificationCenter::class)->name('notifications');

        // Developer outbox for the fake driver: only registered in the local environment.
        if ($this->app->environment('local') && config('zaryab.sms.driver') === 'fake') {
            Route::middleware('web')->group(__DIR__.'/routes.dev.php');
        }
    }
}
