<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Notifications\Services\TemplateService;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.admin')]
#[Title('قالب‌های پیامک')]
class NotificationTemplates extends Component
{
    /** @var array<string, string> */
    public array $texts = [];

    #[Locked]
    public ?string $notice = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('notifications.manage'), 403);
    }

    public function mount(TemplateService $templates): void
    {
        foreach ($templates->editable() as $t) {
            $this->texts[$t['key']] = $t['text'];
        }
    }

    public function save(string $key, TemplateService $templates): void
    {
        $this->resetErrorBag('texts.'.$key);
        try {
            $templates->save($key, (string) ($this->texts[$key] ?? ''), Auth::user());
            $this->notice = 'قالب ذخیره شد.';
        } catch (InvalidArgumentException $e) {
            $this->addError('texts.'.$key, match ($e->getMessage()) {
                'placeholders' => 'فقط از جای‌نگهدارهای مجاز همین قالب استفاده کنید.',
                default => 'متن خالی یا بیش از ۳۰۰ نویسه است.',
            });
        }
    }

    public function restore(string $key, TemplateService $templates): void
    {
        $templates->reset($key, Auth::user());
        $this->texts[$key] = (string) $templates->text($key);
        $this->notice = 'متن پیش‌فرض بازگردانده شد.';
    }

    public function render(TemplateService $templates)
    {
        return view('admin.notification-templates', ['templates' => $templates->editable()]);
    }
}
