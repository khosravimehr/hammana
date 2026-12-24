<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Matching\Assessment\RulesetRepository;
use App\Modules\Questionnaires\Enums\Sensitivity;
use App\Modules\Questionnaires\Models\QuestionnaireDomain;
use App\Modules\Questionnaires\Models\QuestionnaireSubdomain;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Compatibility domains: weight, completeness thresholds, sensitivity and whether members may
 * mark questions in the domain as non-negotiable. Every change produces a new ruleset hash,
 * so stored results always name the settings they were computed under.
 */
#[Layout('components.layouts.admin')]
class QuestionnaireDomains extends Component
{
    public bool $showDomain = false;

    #[Locked]
    public ?int $domainId = null;

    public array $form = [];

    public array $newSubdomain = ['key' => '', 'title' => ''];

    #[Locked]
    public ?string $notice = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('questionnaires.manage'), 403);
    }

    public function edit(int $id): void
    {
        $d = QuestionnaireDomain::findOrFail($id);
        $this->domainId = $d->id;
        $this->form = [
            'title' => $d->title, 'description' => (string) $d->description, 'purpose_text' => (string) $d->purpose_text,
            'weight' => (string) $d->weight, 'min_coverage_pct' => (string) $d->min_coverage_pct, 'min_comparable' => (string) $d->min_comparable,
            'default_sensitivity' => $d->default_sensitivity->value, 'hard_constraints_allowed' => $d->hard_constraints_allowed, 'is_active' => $d->is_active,
        ];
        $this->newSubdomain = ['key' => '', 'title' => ''];
        $this->resetValidation();
        $this->showDomain = true;
    }

    public function save(AuditLogger $audit, RulesetRepository $rulesets): void
    {
        $this->validate([
            'form.title' => ['required', 'string', 'min:2', 'max:150'],
            'form.description' => ['nullable', 'string', 'max:500'],
            'form.purpose_text' => ['nullable', 'string', 'max:500'],
            'form.weight' => ['required', 'numeric', 'between:0.1,5'],
            'form.min_coverage_pct' => ['required', 'integer', 'between:10,100'],
            'form.min_comparable' => ['required', 'integer', 'between:1,20'],
            'form.default_sensitivity' => ['required', Rule::enum(Sensitivity::class)],
        ], [], ['form.weight' => 'وزن', 'form.min_coverage_pct' => 'حداقل پوشش', 'form.min_comparable' => 'حداقل پرسش قابل مقایسه']);

        $d = QuestionnaireDomain::findOrFail($this->domainId);
        $before = $d->only(['weight', 'min_coverage_pct', 'min_comparable', 'hard_constraints_allowed', 'default_sensitivity', 'is_active']);
        $d->update([
            'title' => $this->form['title'], 'description' => $this->form['description'] ?: null, 'purpose_text' => $this->form['purpose_text'] ?: null,
            'weight' => (float) $this->form['weight'], 'min_coverage_pct' => (int) $this->form['min_coverage_pct'], 'min_comparable' => (int) $this->form['min_comparable'],
            'default_sensitivity' => $this->form['default_sensitivity'], 'hard_constraints_allowed' => (bool) $this->form['hard_constraints_allowed'],
            'is_active' => (bool) $this->form['is_active'],
        ]);
        $rulesets->forget();
        $audit->log('questionnaire.domain_updated', $d, ['key' => $d->key, 'before' => $before, 'after' => $d->only(array_keys($before))], Auth::user());
        $this->showDomain = false;
        $this->notice = "حوزهٔ «{$d->title}» ذخیره شد. محاسبه‌های تازه با تنظیمات جدید انجام می‌شود.";
    }

    public function addSubdomain(AuditLogger $audit): void
    {
        $this->validate([
            'newSubdomain.key' => ['required', 'regex:/^[a-z][a-z0-9_]{1,38}$/', Rule::unique('questionnaire_subdomains', 'key')->where('questionnaire_domain_id', $this->domainId)],
            'newSubdomain.title' => ['required', 'string', 'min:2', 'max:150'],
        ], [], ['newSubdomain.key' => 'کلید', 'newSubdomain.title' => 'عنوان']);
        $sub = QuestionnaireSubdomain::create([
            'questionnaire_domain_id' => $this->domainId, 'key' => $this->newSubdomain['key'], 'title' => $this->newSubdomain['title'],
            'sort_order' => (int) QuestionnaireSubdomain::where('questionnaire_domain_id', $this->domainId)->max('sort_order') + 10,
        ]);
        $audit->log('questionnaire.subdomain_created', $sub, ['key' => $sub->key], Auth::user());
        $this->newSubdomain = ['key' => '', 'title' => ''];
    }

    public function render()
    {
        return view('admin.questionnaires.domains', [
            'domains' => QuestionnaireDomain::withCount('questions')->with('subdomains')->ordered()->get(),
            'editing' => $this->domainId ? QuestionnaireDomain::with('subdomains')->find($this->domainId) : null,
            'sensitivities' => Sensitivity::cases(),
        ])->title('حوزه‌های ارزیابی');
    }
}
