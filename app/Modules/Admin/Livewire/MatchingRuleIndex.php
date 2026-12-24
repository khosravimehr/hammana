<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Matching\Enums\Comparison;
use App\Modules\Matching\Enums\RuleKind;
use App\Modules\Matching\Models\MatchingRule;
use App\Modules\Matching\Services\MatchingSources;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.admin')]
#[Title('قواعد تطبیق')]
class MatchingRuleIndex extends Component
{
    public bool $showForm = false;

    #[Locked]
    public ?int $editingId = null;

    public array $form = [];

    #[Locked]
    public ?string $notice = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('matching.manage'), 403);
    }

    public function create(): void
    {
        $this->editingId = null;
        $this->form = ['name' => '', 'kind' => 'weighted', 'weight' => '3', 'comparison' => 'equal', 'left_source' => '', 'right_source' => '', 'tolerance' => '', 'explanation' => '', 'is_active' => true];
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $r = MatchingRule::findOrFail($id);
        $this->editingId = $r->id;
        $this->form = [
            'name' => $r->name, 'kind' => $r->kind->value, 'weight' => (string) $r->weight, 'comparison' => $r->comparison->value,
            'left_source' => $r->left_source, 'right_source' => $r->right_source, 'tolerance' => (string) ($r->tolerance ?? ''),
            'explanation' => $r->explanation, 'is_active' => $r->is_active,
        ];
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(MatchingSources $sources, AuditLogger $audit): void
    {
        $sourceRule = fn () => function (string $attribute, mixed $value, \Closure $fail) use ($sources) {
            if (! $sources->exists((string) $value)) {
                $fail('منبع داده معتبر نیست.');
            }
        };

        $this->validate([
            'form.name' => ['required', 'string', 'min:3', 'max:150'],
            'form.kind' => ['required', Rule::enum(RuleKind::class)],
            'form.weight' => ['required', 'integer', 'between:1,10'],
            'form.comparison' => ['required', Rule::enum(Comparison::class)],
            'form.left_source' => ['required', 'string', $sourceRule()],
            'form.right_source' => ['required', 'string', $sourceRule()],
            'form.tolerance' => [$this->form['comparison'] === 'near' ? 'required' : 'nullable', 'nullable', 'integer', 'between:1,1000'],
            'form.explanation' => ['required', 'string', 'min:5', 'max:200'],
        ], [], [
            'form.name' => 'نام', 'form.weight' => 'وزن', 'form.left_source' => 'سمت عضو', 'form.right_source' => 'سمت فرد مقابل',
            'form.tolerance' => 'تحمل', 'form.explanation' => 'توضیح برای اعضا',
        ]);

        $rule = $this->editingId ? MatchingRule::findOrFail($this->editingId) : new MatchingRule;
        $isNew = ! $rule->exists;
        $rule->fill([
            ...$this->form,
            'weight' => (int) $this->form['weight'],
            'tolerance' => $this->form['tolerance'] === '' ? null : (int) $this->form['tolerance'],
            'is_active' => (bool) $this->form['is_active'],
        ])->save();

        $audit->log($isNew ? 'matching_rule.created' : 'matching_rule.updated', $rule, [
            'name' => $rule->name, 'kind' => $rule->kind->value, 'weight' => $rule->weight, 'active' => $rule->is_active,
        ], Auth::user());

        $this->showForm = false;
        $this->notice = 'قاعده ذخیره شد. هم‌خوانی‌ها با قواعد تازه دوباره محاسبه می‌شوند.';
    }

    public function render(MatchingSources $sources)
    {
        return view('admin.matching-rules', [
            'rules' => MatchingRule::orderByDesc('is_active')->orderBy('kind')->orderByDesc('weight')->get(),
            'catalog' => $sources->catalog(),
            'sources' => $sources,
            'kinds' => RuleKind::cases(),
            'comparisons' => Comparison::cases(),
        ]);
    }
}
