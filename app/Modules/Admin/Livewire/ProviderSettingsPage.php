<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Accounts\Http\Middleware\RequireRecentPassword;
use App\Support\Settings\ProviderSettings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** SMS, identity and payment provider settings (providers.configure + recent password). */
#[Layout('components.layouts.admin')]
#[Title('سرویس‌دهنده‌ها')]
class ProviderSettingsPage extends Component
{
    /** @var array<string, string> non-secret values, keyed by config path with dots replaced */
    public array $values = [];

    /** @var array<string, string> new secret values (empty = unchanged) */
    public array $secrets = [];

    #[Locked]
    public ?string $notice = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('providers.configure'), 403);
    }

    public function mount(ProviderSettings $providers): void
    {
        foreach ($providers->fields() as $key => $field) {
            if ($field['type'] !== 'secret') {
                $this->values[$this->slot($key)] = (string) config($key);
            }
        }
    }

    public function save(string $group, ProviderSettings $providers)
    {
        if (! RequireRecentPassword::isRecent()) {
            session()->put('url.intended', route('admin.providers'));

            return $this->redirectRoute('password.confirm');
        }

        $fields = array_filter($providers->fields(), fn ($f) => $f['group'] === $group);
        abort_if($fields === [], 404);

        $rules = [];
        foreach ($fields as $key => $field) {
            $name = $field['type'] === 'secret' ? 'secrets.'.$this->slot($key) : 'values.'.$this->slot($key);
            $rules[$name] = match ($field['type']) {
                'driver' => ['required', 'in:'.implode(',', array_keys($providers->driverOptions($key)))],
                'url' => ['nullable', 'url:https', 'max:255'],
                'secret' => ['nullable', 'string', 'min:8', 'max:255'],
                default => $field['rules'] ?? ['nullable', 'string', 'max:255'],
            };
        }
        $this->resetErrorBag();
        Validator::make(['values' => $this->values, 'secrets' => $this->secrets], $rules, [
            'in' => 'این گزینه در این محیط مجاز نیست.',
            'url' => 'نشانی باید با https شروع شود.',
            'regex' => 'قالب مقدار درست نیست.',
        ], collect($fields)->mapWithKeys(fn ($f, $k) => [($f['type'] === 'secret' ? 'secrets.' : 'values.').$this->slot($k) => $f['label']])->all())->validate();

        $changed = 0;
        foreach ($fields as $key => $field) {
            if ($field['type'] === 'secret') {
                $new = trim((string) ($this->secrets[$this->slot($key)] ?? ''));
                if ($new !== '') {
                    $providers->set($key, $new, Auth::user());
                    $changed++;
                }
            } else {
                $new = trim((string) ($this->values[$this->slot($key)] ?? ''));
                if ($new !== (string) config($key)) {
                    $new === '' ? $providers->clear($key, Auth::user()) : $providers->set($key, $new, Auth::user());
                    $changed++;
                }
            }
        }

        $this->secrets = [];
        $this->notice = $changed ? 'تنظیمات '.config("zaryab-providers.{$group}.label").' ذخیره شد و از درخواست بعدی به کار می‌رود.' : 'تغییری برای ذخیره نبود.';

        return null;
    }

    public function clear(string $key, ProviderSettings $providers)
    {
        if (! RequireRecentPassword::isRecent()) {
            session()->put('url.intended', route('admin.providers'));

            return $this->redirectRoute('password.confirm');
        }
        abort_unless(isset($providers->fields()[$key]), 404);

        $providers->clear($key, Auth::user());
        $this->notice = 'مقدار ذخیره‌شده حذف شد؛ مقدار فایل پیکربندی سرور (.env) به کار می‌رود.';

        return null;
    }

    public function render(ProviderSettings $providers)
    {
        $groups = [];
        $overrides = $providers->overrides();
        foreach (config('zaryab-providers') as $group => $def) {
            $groups[$group] = $def + ['rows' => collect($def['fields'])->map(fn ($field, $key) => $field + [
                'key' => $key,
                'slot' => $this->slot($key),
                'options' => $field['type'] === 'driver' ? $providers->driverOptions($key) : [],
                'overridden' => isset($overrides[$key]),
                'configured' => filled(config($key)),
            ])->all()];
        }

        return view('admin.providers', ['groups' => $groups]);
    }

    /** Livewire property paths cannot contain dots. */
    private function slot(string $key): string
    {
        return str_replace('.', '__', $key);
    }
}
