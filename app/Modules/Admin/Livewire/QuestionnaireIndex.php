<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Matching\Assessment\RulesetRepository;
use App\Modules\Questionnaires\Enums\VersionStatus;
use App\Modules\Questionnaires\Models\Questionnaire;
use App\Modules\Questionnaires\Models\QuestionnaireDomain;
use App\Modules\Questionnaires\Services\QuestionnaireAuthoring;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Questionnaires with their published and draft versions; creating new ones. */
#[Layout('components.layouts.admin')]
class QuestionnaireIndex extends Component
{
    public bool $showCreate = false;

    public array $form = ['key' => '', 'title' => '', 'description' => '', 'domain_id' => '', 'estimated_minutes' => '5'];

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('questionnaires.manage'), 403);
    }

    public function create(QuestionnaireAuthoring $authoring)
    {
        $this->validate([
            'form.key' => ['required', 'regex:/^[a-z][a-z0-9_.]{1,58}$/', Rule::unique('questionnaires', 'key')],
            'form.title' => ['required', 'string', 'min:2', 'max:150'],
            'form.description' => ['nullable', 'string', 'max:500'],
            'form.domain_id' => ['nullable', Rule::exists('questionnaire_domains', 'id')],
            'form.estimated_minutes' => ['required', 'integer', 'min:1', 'max:120'],
        ], [], ['form.key' => 'کلید', 'form.title' => 'عنوان', 'form.estimated_minutes' => 'زمان تقریبی']);

        $q = $authoring->createQuestionnaire([
            'key' => $this->form['key'], 'title' => $this->form['title'], 'description' => $this->form['description'] ?: null,
            'questionnaire_domain_id' => $this->form['domain_id'] ?: null, 'estimated_minutes' => (int) $this->form['estimated_minutes'],
            'is_active' => false,
        ], Auth::user());

        return $this->redirect(route('admin.questionnaires.edit', $q));
    }

    /** Offering a questionnaire to members requires a published version. */
    public function toggleActive(int $id, AuditLogger $audit): void
    {
        $q = Questionnaire::findOrFail($id);
        if (! $q->is_active && ! $q->versions()->where('status', VersionStatus::Published->value)->exists()) {
            $this->addError('active', 'پرسشنامه تا نسخهٔ منتشرشده نداشته باشد به اعضا نمایش داده نمی‌شود.');

            return;
        }
        $q->update(['is_active' => ! $q->is_active]);
        app(RulesetRepository::class)->forget();
        $audit->log($q->is_active ? 'questionnaire.activated' : 'questionnaire.deactivated', $q, ['key' => $q->key], Auth::user());
    }

    public function render()
    {
        $questionnaires = Questionnaire::with(['domain', 'versions' => fn ($q) => $q->select('id', 'questionnaire_id', 'version', 'status', 'published_at')])
            ->orderByRaw("CASE WHEN kind = 'basic' THEN 0 ELSE 1 END")->orderBy('sort_order')->orderBy('id')->get();
        $itemCounts = DB::table('questionnaire_version_items')->selectRaw('questionnaire_version_id, COUNT(*) as c')->groupBy('questionnaire_version_id')->pluck('c', 'questionnaire_version_id');

        return view('admin.questionnaires.index', [
            'questionnaires' => $questionnaires, 'itemCounts' => $itemCounts,
            'domains' => QuestionnaireDomain::ordered()->get(),
        ])->title('پرسشنامه‌ها');
    }
}
