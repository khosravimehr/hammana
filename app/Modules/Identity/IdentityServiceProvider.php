<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Console\RetryDueVerificationsCommand;
use App\Modules\Identity\Contracts\MobileOwnershipVerifier;
use App\Modules\Identity\Contracts\NationalIdentityVerifier;
use App\Modules\Identity\Livewire\IdentityCenter;
use App\Modules\Identity\Providers\FakeMobileOwnershipVerifier;
use App\Modules\Identity\Providers\FakeNationalIdentityVerifier;
use App\Modules\Identity\Providers\ZohalClient;
use App\Modules\Identity\Providers\ZohalMobileOwnershipVerifier;
use App\Modules\Identity\Providers\ZohalNationalIdentityVerifier;
use App\Modules\Identity\Services\IdentityVerificationService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use RuntimeException;

class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ZohalClient::class, function () {
            $config = config('zaryab.identity.zohal');
            if (blank($config['token'] ?? null)) {
                throw new RuntimeException('ZOHAL_TOKEN is not configured.');
            }

            return new ZohalClient($config);
        });

        $this->app->bind(NationalIdentityVerifier::class, fn ($app) => match ($this->driver('driver_a')) {
            'fake' => new FakeNationalIdentityVerifier(config('zaryab.identity.fake.scenarios', [])),
            'zohal' => new ZohalNationalIdentityVerifier($app->make(ZohalClient::class)),
        });

        $this->app->bind(MobileOwnershipVerifier::class, fn ($app) => match ($this->driver('driver_b')) {
            'fake' => new FakeMobileOwnershipVerifier(config('zaryab.identity.fake.scenarios', [])),
            'zohal' => new ZohalMobileOwnershipVerifier($app->make(ZohalClient::class)),
        });

        $this->app->singleton(IdentityVerificationService::class);
    }

    public function boot(): void
    {
        Livewire::component('identity.center', IdentityCenter::class);

        Route::middleware('web')->group(__DIR__.'/routes.php');

        if ($this->app->runningInConsole()) {
            $this->commands([RetryDueVerificationsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('identity:retry-due')->everyMinute()->withoutOverlapping()->onOneServer();
        });
    }

    private function driver(string $key): string
    {
        $driver = (string) config("zaryab.identity.{$key}");

        if ($driver === 'fake' && $this->app->environment('production')) {
            throw new RuntimeException('The fake identity driver cannot be used in production. Set IDENTITY_A_DRIVER / IDENTITY_B_DRIVER.');
        }
        if (! in_array($driver, ['fake', 'zohal'], true)) {
            throw new RuntimeException("Unknown identity driver [{$driver}].");
        }

        return $driver;
    }
}
