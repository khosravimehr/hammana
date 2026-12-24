<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Settings\ProviderSettings;
use App\Support\Settings\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Stack traces must never carry argument values (national IDs, mobiles, codes)
        // into logs or error pages. php.ini-production sets this too; enforce it everywhere.
        ini_set('zend.exception_ignore_args', '1');

        $this->app->singleton(AuditLogger::class);
        // Queue workers must observe changes to the identity lookup mode between jobs.
        $this->app->scoped(Settings::class);
    }

    public function boot(): void
    {
        // Catch N+1 lazy loading and silently dropped mass-assignment in development and tests.
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        Password::defaults(fn () => Password::min(8)->max(128)->letters()->numbers());

        // Super admins pass every permission and policy check.
        Gate::before(fn (User $user) => $user->hasRole('super_admin') ? true : null);

        Paginator::defaultView('components.ui.pagination');

        // Provider credentials edited in the admin panel override the .env values.
        $this->app->make(ProviderSettings::class)->apply();
    }
}
