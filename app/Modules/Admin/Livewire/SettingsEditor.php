<?php

namespace App\Modules\Admin\Livewire;

use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.admin')]
#[Title('تنظیمات')]
class SettingsEditor extends Component
{
    /** @var array<string, mixed> setting key (dots replaced by "__") → value */
    public array $values = [];

    #[Locked]
    public ?string $notice = null;

    /** Runs on every request, including Livewire updates. */
    public function boot(): void
    {
        abort_unless(Auth::user()?->can('settings.manage'), 403);
    }

    public function mount(Settings $settings): void
    {
        foreach (array_keys($settings->definitions()) as $key) {
            $this->values[$this->field($key)] = $settings->get($key);
        }
    }

    public function save(Settings $settings): void
    {
        abort_unless(Auth::user()->can('settings.manage'), 403);

        $this->notice = null;
        $this->resetErrorBag();
        $changed = 0;

        foreach ($settings->definitions() as $key => $definition) {
            $field = $this->field($key);

            try {
                $before = $settings->get($key);
                $settings->set($key, $this->values[$field] ?? $definition['default'], Auth::user());
                $changed += $settings->get($key) !== $before ? 1 : 0;
            } catch (InvalidArgumentException) {
                $this->addError('values.'.$field, $this->message($definition));
            }
        }

        if ($this->getErrorBag()->isEmpty()) {
            $this->notice = $changed > 0 ? 'تنظیمات ذخیره شد.' : 'تغییری برای ذخیره وجود نداشت.';
        }
    }

    public function render(Settings $settings)
    {
        $groups = [];
        foreach ($settings->definitions() as $key => $definition) {
            $groups[$definition['group']][$key] = $definition + ['field' => $this->field($key)];
        }

        return view('admin.settings', ['groups' => $groups, 'groupLabels' => config('zaryab-settings.groups')]);
    }

    private function field(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    private function message(array $definition): string
    {
        return match ($definition['type']) {
            'int' => 'عددی بین '.fa_num($definition['min'] ?? 0).' و '.fa_num($definition['max'] ?? PHP_INT_MAX).' وارد کنید.',
            default => 'مقدار واردشده معتبر نیست.',
        };
    }
}
