<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Members\Enums\AttributeType;
use App\Modules\Members\Models\ProfileAttribute;
use App\Modules\Members\Services\ProfileAttributeService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Admin-defined profile fields. Fields are deactivated rather than deleted. */
#[Layout('components.layouts.admin')]
#[Title('فیلدهای پروفایل')]
class ProfileAttributeIndex extends Component
{
    public bool $showForm = false;

    #[Locked]
    public ?int $editingId = null;

    public string $label = '';

    public string $type = 'select';

    public string $help_text = '';

    public string $min = '';

    public string $max = '';

    public bool $is_required = false;

    public bool $is_active = true;

    public bool $visible_to_members = true;

    public bool $is_filterable = false;

    public string $sort_order = '0';

    /** @var list<array{value: ?string, label: string}> */
    public array $options = [];

    #[Locked]
    public ?string $notice = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('profile_attributes.manage'), 403);
    }

    public function create(): void
    {
        $this->resetForm();
        $this->options = [['value' => null, 'label' => ''], ['value' => null, 'label' => '']];
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $attribute = ProfileAttribute::findOrFail($id);
        $this->resetForm();
        $this->editingId = $attribute->id;
        $this->label = $attribute->label;
        $this->type = $attribute->type->value;
        $this->help_text = (string) $attribute->help_text;
        $this->min = $attribute->min === null ? '' : (string) $attribute->min;
        $this->max = $attribute->max === null ? '' : (string) $attribute->max;
        $this->is_required = $attribute->is_required;
        $this->is_active = $attribute->is_active;
        $this->visible_to_members = $attribute->visible_to_members;
        $this->is_filterable = $attribute->is_filterable;
        $this->sort_order = (string) $attribute->sort_order;
        $this->options = array_map(fn ($o) => ['value' => $o['value'], 'label' => $o['label']], $attribute->options ?? []);
        $this->showForm = true;
    }

    public function addOption(): void
    {
        $this->options[] = ['value' => null, 'label' => ''];
    }

    public function removeOption(int $index): void
    {
        unset($this->options[$index]);
        $this->options = array_values($this->options);
    }

    public function save(ProfileAttributeService $service): void
    {
        $hasOptions = AttributeType::tryFrom($this->type)?->hasOptions() ?? false;

        $this->validate([
            'label' => ['required', 'string', 'min:2', 'max:120'],
            'type' => ['required', Rule::enum(AttributeType::class)],
            'help_text' => ['nullable', 'string', 'max:255'],
            'min' => ['nullable', 'integer'],
            'max' => ['nullable', 'integer', 'gte:min'],
            'sort_order' => ['required', 'integer', 'between:0,1000'],
            'options' => [$hasOptions ? 'array' : 'nullable'],
            'options.*.label' => [$hasOptions ? 'nullable' : 'nullable', 'string', 'max:80'],
        ], [], ['label' => 'عنوان', 'type' => 'نوع', 'min' => 'حداقل', 'max' => 'حداکثر', 'sort_order' => 'ترتیب']);

        try {
            $service->saveDefinition($this->editingId ? ProfileAttribute::findOrFail($this->editingId) : null, [
                'label' => $this->label,
                'type' => $this->type,
                'help_text' => $this->help_text,
                'min' => $this->min === '' ? null : (int) $this->min,
                'max' => $this->max === '' ? null : (int) $this->max,
                'is_required' => $this->is_required,
                'is_active' => $this->is_active,
                'visible_to_members' => $this->visible_to_members,
                'is_filterable' => $this->is_filterable,
                'sort_order' => (int) $this->sort_order,
                'options' => $this->options,
            ], Auth::user());
        } catch (InvalidArgumentException $e) {
            match ($e->getMessage()) {
                'type_locked' => $this->addError('type', 'اعضا به این فیلد پاسخ داده‌اند؛ نوع آن قابل تغییر نیست. فیلد تازه‌ای بسازید.'),
                'options_required' => $this->addError('options', 'دست‌کم دو گزینه وارد کنید.'),
                default => $this->addError('label', 'ذخیره ممکن نشد.'),
            };

            return;
        }

        $this->notice = $this->editingId ? 'فیلد به‌روزرسانی شد.' : 'فیلد تازه ساخته شد.';
        $this->showForm = false;
        $this->resetForm();
    }

    public function render()
    {
        return view('admin.profile-attributes', [
            'fields' => ProfileAttribute::withCount('values')->orderBy('sort_order')->orderBy('id')->get(),
            'types' => AttributeType::cases(),
        ]);
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'label', 'type', 'help_text', 'min', 'max', 'is_required', 'is_active', 'visible_to_members', 'is_filterable', 'sort_order', 'options');
        $this->resetValidation();
    }
}
