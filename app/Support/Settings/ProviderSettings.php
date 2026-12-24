<?php

namespace App\Support\Settings;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Admin-edited provider credentials/options (config/zaryab-providers.php). Values are
 * encrypted in provider_settings and applied over the .env-based config at boot.
 * Secret values are write-only: the UI only learns whether one is set.
 */
class ProviderSettings
{
    public const CACHE_KEY = 'zaryab.provider-settings.v1';

    public function __construct(private readonly AuditLogger $audit) {}

    /** Applies saved overrides to the runtime config (AppServiceProvider::boot). */
    public function apply(): void
    {
        try {
            $rows = Cache::rememberForever(self::CACHE_KEY, fn () => DB::table('provider_settings')->pluck('value', 'key')->all());
        } catch (QueryException) {
            return;   // table not migrated yet
        }

        $known = $this->fields();
        foreach ($rows as $key => $encrypted) {
            if (! isset($known[$key])) {
                continue;
            }
            try {
                config([$key => Crypt::decryptString($encrypted)]);
            } catch (DecryptException) {
                report(new \RuntimeException("Provider setting {$key} cannot be decrypted (APP_KEY changed?)."));
            }
        }
    }

    /** @return array<string, array{label: string, type: string, options?: array<string, string>, rules?: list<string>, group: string}> */
    public function fields(): array
    {
        $fields = [];
        foreach (config('zaryab-providers') as $group => $def) {
            foreach ($def['fields'] as $key => $field) {
                $fields[$key] = $field + ['group' => $group];
            }
        }

        return $fields;
    }

    /** Options a driver field offers here: never "fake" in production. */
    public function driverOptions(string $key): array
    {
        $options = $this->fields()[$key]['options'] ?? [];

        return app()->isProduction() ? Arr::except($options, 'fake') : $options;
    }

    /** @return array<string, array{overridden: bool, updated_at: ?string}> */
    public function overrides(): array
    {
        return DB::table('provider_settings')->get(['key', 'updated_at'])
            ->mapWithKeys(fn ($r) => [$r->key => ['overridden' => true, 'updated_at' => $r->updated_at]])->all();
    }

    /**
     * Saves one value. Null/'' for a secret means "leave unchanged" and is not passed here.
     *
     * @throws AuthorizationException
     */
    public function set(string $key, string $value, User $actor): void
    {
        $this->authorize($actor);
        $field = $this->fields()[$key] ?? throw new InvalidArgumentException('unknown');

        if ($field['type'] === 'driver' && ! array_key_exists($value, $this->driverOptions($key))) {
            throw new InvalidArgumentException('driver');
        }

        DB::table('provider_settings')->updateOrInsert(['key' => $key], [
            'value' => Crypt::encryptString($value), 'updated_by' => $actor->id, 'updated_at' => now(),
        ]);
        // The value itself is never written to the audit log.
        $this->audit->log('providers.updated', null, ['key' => $key, 'secret' => $field['type'] === 'secret'] + ($field['type'] === 'driver' ? ['value' => $value] : []), $actor);
        $this->flush();
    }

    /** Removes the override; the .env value applies again. */
    public function clear(string $key, User $actor): void
    {
        $this->authorize($actor);
        isset($this->fields()[$key]) || throw new InvalidArgumentException('unknown');

        if (DB::table('provider_settings')->where('key', $key)->delete()) {
            $this->audit->log('providers.cleared', null, ['key' => $key], $actor);
            $this->flush();
        }
    }

    private function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        // Long-running queue workers hold provider clients: let them restart gracefully.
        rescue(fn () => Artisan::call('queue:restart'), report: false);
    }

    /** @throws AuthorizationException */
    private function authorize(User $actor): void
    {
        if (! $actor->can('providers.configure')) {
            throw new AuthorizationException;
        }
    }
}
