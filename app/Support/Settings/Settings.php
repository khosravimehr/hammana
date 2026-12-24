<?php

namespace App\Support\Settings;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Typed, admin-editable business settings. Definitions (type, bounds, default)
 * come from config/zaryab-settings.php; overrides are rows in system_settings.
 */
class Settings
{
    private const CACHE_KEY = 'zaryab.settings.v1';

    /** @var array<string, mixed>|null */
    private ?array $overrides = null;

    public function __construct(private readonly AuditLogger $audit) {}

    public function get(string $key): mixed
    {
        $definition = $this->definition($key);
        $overrides = $this->overrides();

        return array_key_exists($key, $overrides)
            ? $this->cast($definition, $overrides[$key])
            : $definition['default'];
    }

    /** @return array<string, array<string, mixed>> */
    public function definitions(?string $group = null): array
    {
        $all = config('zaryab-settings.definitions', []);

        return $group === null ? $all : array_filter($all, fn ($d) => $d['group'] === $group);
    }

    /**
     * Validates and stores a value, then writes an audit record.
     *
     * @throws InvalidArgumentException when the value does not satisfy the definition
     */
    public function set(string $key, mixed $value, ?User $actor = null): void
    {
        $definition = $this->definition($key);
        $value = $this->validate($key, $definition, $value);
        $old = $this->get($key);

        if ($old === $value) {
            return;
        }

        DB::table('system_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => json_encode($value, JSON_UNESCAPED_UNICODE), 'updated_by' => $actor?->id, 'updated_at' => now()],
        );

        $this->flush();
        $this->audit->log('settings.updated', null, ['key' => $key, 'old' => $old, 'new' => $value], $actor);
    }

    public function flush(): void
    {
        $this->overrides = null;
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, mixed> */
    private function definition(string $key): array
    {
        // Keys contain dots, so index the array instead of using config() dot paths.
        $definition = config('zaryab-settings.definitions', [])[$key] ?? null;

        if (! is_array($definition)) {
            throw new InvalidArgumentException("Unknown setting [{$key}].");
        }

        return $definition;
    }

    /** @return array<string, mixed> */
    private function overrides(): array
    {
        return $this->overrides ??= Cache::rememberForever(self::CACHE_KEY, fn () => DB::table('system_settings')
            ->pluck('value', 'key')
            ->map(fn ($json) => json_decode($json, true))
            ->all());
    }

    private function cast(array $definition, mixed $value): mixed
    {
        return match ($definition['type']) {
            'int' => (int) $value,
            'bool' => (bool) $value,
            default => (string) $value,
        };
    }

    private function validate(string $key, array $definition, mixed $value): mixed
    {
        switch ($definition['type']) {
            case 'int':
                if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                    throw new InvalidArgumentException("Setting [{$key}] must be an integer.");
                }
                $value = (int) $value;
                if (isset($definition['min']) && $value < $definition['min']) {
                    throw new InvalidArgumentException("Setting [{$key}] must be at least {$definition['min']}.");
                }
                if (isset($definition['max']) && $value > $definition['max']) {
                    throw new InvalidArgumentException("Setting [{$key}] must be at most {$definition['max']}.");
                }

                return $value;
            case 'bool':
                return filter_var($value, FILTER_VALIDATE_BOOL);
            default:
                $value = trim((string) $value);
                if (isset($definition['max']) && mb_strlen($value) > $definition['max']) {
                    throw new InvalidArgumentException("Setting [{$key}] is too long.");
                }

                return $value;
        }
    }
}
