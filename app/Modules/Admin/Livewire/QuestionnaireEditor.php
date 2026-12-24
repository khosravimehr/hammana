<?php

namespace App\Modules\Admin\Livewire;

use App\Models\User;
use App\Modules\Questionnaires\Enums\Facet;
use App\Modules\Questionnaires\Enums\MatchMethod;
use App\Modules\Questionnaires\Enums\MatchStrategy;
use App\Modules\Questionnaires\Enums\QuestionType;
use App\Modules\Questionnaires\Enums\Sensitivity;
use App\Modules\Questionnaires\Enums\VersionStatus;
use App\Modules\Questionnaires\Enums\Visibility;
use App\Modules\Questionnaires\Models\FrozenGuard;
use App\Modules\Questionnaires\Models\Question;
use App\Modules\Questionnaires\Models\QuestionCondition;
use App\Modules\Questionnaires\Models\Questionnaire;
use App\Modules\Questionnaires\Models\QuestionnaireAssignment;
use App\Modules\Questionnaires\Models\QuestionnaireDomain;
use App\Modules\Questionnaires\Models\QuestionnaireVersion;
use App\Modules\Questionnaires\Models\QuestionVersion;
use App\Modules\Questionnaires\Services\MemberQuestionnaires;
use App\Modules\Questionnaires\Services\QuestionnaireAuthoring;
use App\Support\Audit\AuditLogger;
use App\Support\Iran\Digits;
use App\Support\Iran\Jalali;
use App\Support\Iran\Mobile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * One questionnaire's versions. Published versions are read-only; all editing happens in
 * a draft (questions, options, facets, matching rules, conditions, order). Editing a
 * question that a published version uses creates a new question version automatically.
 */
#[Layout('components.layouts.admin')]
class QuestionnaireEditor extends Component
{
    #[Locked]
    public int $questionnaireId;

    #[Url(as: 'v')]
    public ?int $versionId = null;

    #[Locked]
    public ?string $notice = null;

    // Question form (modal)
    public bool $showQuestion = false;

    #[Locked]
    public ?int $editingQuestionId = null;

    public array $q = [];

    /** @var list<array{value: string, label: string, ordinal: string, description: string}> */
    public array $options = [];

    /** @var list<array{strategy: string, method: string, left: string, right: string, right_key: string, params: string, combine: string, share: string}> */
    public array $rules = [];

    // Conditions (modal)
    public bool $showConditions = false;

    #[Locked]
    public ?int $conditionTarget = null;

    /** @var list<array{group: string, key: string, facet: string, operator: string, value: string}> */
    public array $conditions = [];

    // Publishing (modal)
    public bool $showPublish = false;

    public string $publishSummary = '';

    public string $attachKey = '';

    /** @var array{audience: string, member: string, from: string, until: string, required: bool} */
    public array $assign = ['audience' => 'all_members', 'member' => '', 'from' => '', 'until' => '', 'required' => false];

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('questionnaires.manage'), 403);
    }

    public function mount(Questionnaire $questionnaire): void
    {
        $this->questionnaireId = $questionnaire->id;
    }

    private function questionnaire(): Questionnaire
    {
        return Questionnaire::findOrFail($this->questionnaireId);
    }

    private function version(): ?QuestionnaireVersion
    {
        $versions = $this->questionnaire()->versions();
        $chosen = $this->versionId ? (clone $versions)->find($this->versionId) : null;

        return $chosen
            ?? (clone $versions)->where('status', VersionStatus::Draft->value)->first()
            ?? (clone $versions)->where('status', VersionStatus::Published->value)->first()
            ?? $versions->first();
    }

    private function draft(): QuestionnaireVersion
    {
        $version = $this->version();
        abort_unless($version && $version->isDraft(), 422, 'فقط پیش‌نویس قابل ویرایش است.');

        return $version;
    }

    public function createDraft(QuestionnaireAuthoring $authoring): void
    {
        $draft = $authoring->draftFor($this->questionnaire(), Auth::user());
        $this->versionId = $draft->id;
        $this->notice = 'پیش‌نویس نسخهٔ '.fa_num($draft->version).' از روی نسخهٔ منتشرشده ساخته شد.';
    }

    public function discardDraft(QuestionnaireAuthoring $authoring): void
    {
        $authoring->discardDraft($this->draft(), Auth::user());
        $this->versionId = null;
        $this->notice = 'پیش‌نویس کنار گذاشته شد.';
    }

    public function publish(QuestionnaireAuthoring $authoring): void
    {
        abort_unless(Auth::user()->can('questionnaires.publish'), 403);
        $this->validate(['publishSummary' => ['required', 'string', 'min:5', 'max:500']], [], ['publishSummary' => 'خلاصهٔ تغییرات']);
        try {
            $version = $authoring->publish($this->draft(), Auth::user(), $this->publishSummary);
        } catch (InvalidArgumentException $e) {
            $this->addError('publishSummary', 'انتشار ممکن نیست؛ ایرادهای فهرست‌شده را برطرف کنید.');

            return;
        }
        $this->showPublish = false;
        $this->publishSummary = '';
        $this->versionId = $version->id;
        $this->notice = 'نسخهٔ '.fa_num($version->version).' منتشر شد. نسخهٔ قبلی بایگانی شد و پاسخ‌های اعضا حفظ شده است.';
    }

    public function moveItem(int $itemId, int $direction, QuestionnaireAuthoring $authoring): void
    {
        $authoring->moveItem($this->draft(), $itemId, $direction);
    }

    public function removeItem(int $itemId, QuestionnaireAuthoring $authoring): void
    {
        $authoring->removeItem($this->draft(), $itemId);
        $this->notice = 'پرسش از این پیش‌نویس برداشته شد. پرسش و پاسخ‌های قبلی آن پاک نمی‌شوند.';
    }

    public function attachExisting(QuestionnaireAuthoring $authoring): void
    {
        $question = Question::where('key', trim($this->attachKey))->first();
        if ($question === null || $question->current_version_id === null) {
            $this->addError('attachKey', 'پرسش منتشرشده‌ای با این کلید پیدا نشد.');

            return;
        }
        $authoring->attachQuestion($this->draft(), $question);
        $this->attachKey = '';
    }

    // ---- Question form ------------------------------------------------------------------

    public function newQuestion(): void
    {
        $this->draft();
        $this->editingQuestionId = null;
        $this->q = [
            'key' => '', 'domain_id' => (string) ($this->questionnaire()->questionnaire_domain_id ?? ''), 'subdomain_id' => '', 'type' => 'single',
            'title' => '', 'topic' => '', 'description' => '', 'example' => '', 'purpose' => '', 'facets' => ['self'], 'primary' => 'self',
            'label_self' => '', 'label_preference' => '', 'label_expectation' => '', 'min' => '', 'max' => '', 'step' => '', 'unit' => '',
            'min_label' => '', 'max_label' => '', 'max_choices' => '', 'required' => false, 'sensitivity' => 'low', 'visibility' => 'summary',
            'importance' => '2', 'weight' => '2', 'dealbreaker' => false, 'complementary' => '',
        ];
        $this->options = [['value' => '', 'label' => '', 'ordinal' => '', 'description' => ''], ['value' => '', 'label' => '', 'ordinal' => '', 'description' => '']];
        $this->rules = [];
        $this->resetValidation();
        $this->showQuestion = true;
    }

    public function editQuestion(int $questionVersionId): void
    {
        $v = QuestionVersion::with(['question', 'options', 'rules'])->findOrFail($questionVersionId);
        $this->editingQuestionId = $v->question_id;
        $labels = $v->facet_labels ?? [];
        $this->q = [
            'key' => $v->question->key, 'domain_id' => (string) ($v->question->questionnaire_domain_id ?? ''), 'subdomain_id' => (string) ($v->question->questionnaire_subdomain_id ?? ''),
            'type' => $v->type->value, 'title' => $v->title, 'topic' => (string) $v->topic, 'description' => (string) $v->description,
            'example' => (string) $v->example_text, 'purpose' => (string) $v->purpose_text, 'facets' => $v->facets, 'primary' => $v->primary_facet,
            'label_self' => $labels['self'] ?? '', 'label_preference' => $labels['preference'] ?? '', 'label_expectation' => $labels['expectation'] ?? '',
            'min' => (string) $v->min, 'max' => (string) $v->max, 'step' => (string) $v->step, 'unit' => (string) $v->unit,
            'min_label' => (string) $v->min_label, 'max_label' => (string) $v->max_label, 'max_choices' => (string) $v->max_choices,
            'required' => $v->is_required, 'sensitivity' => $v->sensitivity->value, 'visibility' => $v->visibility->value,
            'importance' => (string) $v->default_importance, 'weight' => (string) $v->weight, 'dealbreaker' => $v->dealbreaker_allowed,
            'complementary' => (string) $v->complementary_question_key,
        ];
        $this->options = $v->options->map(fn ($o) => ['value' => $o->value, 'label' => $o->label, 'ordinal' => (string) $o->ordinal, 'description' => (string) $o->description])->all();
        $this->rules = $v->rules->map(fn ($r) => [
            'strategy' => $r->strategy->value, 'method' => $r->method->value, 'left' => $r->left_facet, 'right' => $r->right_facet,
            'right_key' => (string) $r->right_question_key, 'params' => $r->params ? json_encode($r->params, JSON_UNESCAPED_UNICODE) : '',
            'combine' => $r->combine, 'share' => (string) $r->share,
        ])->all();
        $this->resetValidation();
        $this->showQuestion = true;
    }

    public function addOption(): void
    {
        $this->options[] = ['value' => '', 'label' => '', 'ordinal' => '', 'description' => ''];
    }

    public function removeOption(int $index): void
    {
        unset($this->options[$index]);
        $this->options = array_values($this->options);
    }

    public function addRule(): void
    {
        $this->rules[] = ['strategy' => 'similarity', 'method' => 'matrix', 'left' => $this->q['primary'] ?? 'self', 'right' => $this->q['primary'] ?? 'self', 'right_key' => '', 'params' => '', 'combine' => 'mean', 'share' => '1'];
    }

    public function removeRule(int $index): void
    {
        unset($this->rules[$index]);
        $this->rules = array_values($this->rules);
    }

    public function saveQuestion(QuestionnaireAuthoring $authoring): void
    {
        $draft = $this->draft();
        $type = QuestionType::tryFrom($this->q['type'] ?? '');
        $facets = Facet::cases();
        $this->validate([
            'q.key' => $this->editingQuestionId ? [] : ['required', 'regex:/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)?$/', 'max:60', Rule::unique('questions', 'key')],
            'q.domain_id' => ['nullable', Rule::exists('questionnaire_domains', 'id')],
            'q.subdomain_id' => ['nullable', Rule::exists('questionnaire_subdomains', 'id')->where('questionnaire_domain_id', $this->q['domain_id'] ?: 0)],
            'q.type' => ['required', Rule::enum(QuestionType::class)],
            'q.title' => ['required', 'string', 'min:5', 'max:400'],
            'q.topic' => ['nullable', 'string', 'max:80'],
            'q.description' => ['nullable', 'string', 'max:600'],
            'q.example' => ['nullable', 'string', 'max:400'],
            'q.purpose' => ['required', 'string', 'min:10', 'max:400'],
            'q.facets' => ['required', 'array', 'min:1'],
            'q.facets.*' => [Rule::in(array_map(fn ($f) => $f->value, $facets))],
            'q.primary' => ['required', Rule::in(array_intersect(Facet::VALUE_FACETS, (array) ($this->q['facets'] ?? [])))],
            'q.min' => [$type?->hasBounds() ? 'required' : 'nullable', 'nullable', 'integer'],
            'q.max' => [$type?->hasBounds() ? 'required' : 'nullable', 'nullable', 'integer', 'gt:q.min'],
            'q.max_choices' => ['nullable', 'integer', 'min:1', 'max:20'],
            'q.sensitivity' => ['required', Rule::enum(Sensitivity::class)],
            'q.visibility' => ['required', Rule::enum(Visibility::class)],
            'q.importance' => ['required', 'integer', 'between:1,3'],
            'q.weight' => ['required', 'integer', 'between:1,5'],
            'q.complementary' => ['nullable', 'string', Rule::exists('questions', 'key')],
            'options' => $type?->hasOptions() ? ['array', 'min:2'] : ['array'],
            'options.*.value' => $type?->hasOptions() ? ['required', 'regex:/^[a-z0-9_]{1,60}$/', 'distinct'] : ['nullable'],
            'options.*.label' => $type?->hasOptions() ? ['required', 'string', 'max:150'] : ['nullable'],
            'options.*.ordinal' => ['nullable', 'integer', 'between:-100,100'],
            'rules.*.strategy' => ['required', Rule::in(['similarity', 'complementarity', 'constraint'])],
            'rules.*.method' => ['required', Rule::enum(MatchMethod::class)],
            'rules.*.left' => ['required', Rule::in(Facet::VALUE_FACETS)],
            'rules.*.right' => ['required', Rule::in(Facet::VALUE_FACETS)],
            'rules.*.right_key' => ['nullable', Rule::exists('questions', 'key')],
            'rules.*.combine' => ['required', Rule::in(['mean', 'min'])],
            'rules.*.share' => ['required', 'numeric', 'between:0.05,1'],
        ], [], [
            'q.key' => 'کلید', 'q.title' => 'متن پرسش', 'q.purpose' => 'هدف پرسش', 'q.facets' => 'بخش‌های پاسخ', 'q.primary' => 'بخش اصلی',
            'q.min' => 'کمینه', 'q.max' => 'بیشینه', 'options' => 'گزینه‌ها', 'q.complementary' => 'پرسش مکمل',
        ]);

        $rules = [];
        foreach ($this->rules as $i => $r) {
            $params = trim($r['params']) === '' ? [] : json_decode($r['params'], true);
            if (! is_array($params)) {
                throw ValidationException::withMessages(["rules.{$i}.params" => 'پارامترها باید JSON معتبر باشد، مثلاً {"tolerance": 1}.']);
            }
            $rules[] = [$r['strategy'], $r['method'], $r['left'], $r['right'], $r['right_key'] ?: null, $params, $r['combine'], (float) $r['share']];
        }
        if ($rules !== [] && abs(array_sum(array_column($rules, 7)) - 1) > 0.01) {
            throw ValidationException::withMessages(['rules' => 'مجموع سهم قاعده‌ها باید ۱ باشد.']);
        }
        if ($type?->isFreeText() && $rules !== []) {
            throw ValidationException::withMessages(['rules' => 'پاسخ متنی آزاد نمی‌تواند قاعدهٔ تطبیق داشته باشد.']);
        }

        $labels = array_filter(['self' => $this->q['label_self'], 'preference' => $this->q['label_preference'], 'expectation' => $this->q['label_expectation']]);
        $int = fn ($v) => $v === '' || $v === null ? null : (int) $v;
        $spec = [
            'key' => $this->q['key'], 'domain_id' => $int($this->q['domain_id']), 'subdomain_id' => $int($this->q['subdomain_id']),
            'type' => $this->q['type'], 'title' => $this->q['title'], 'topic' => $this->q['topic'] ?: null, 'description' => $this->q['description'] ?: null,
            'example' => $this->q['example'] ?: null, 'purpose' => $this->q['purpose'], 'facets' => array_values($this->q['facets']), 'primary' => $this->q['primary'],
            'facet_labels' => $labels ?: null, 'min' => $int($this->q['min']), 'max' => $int($this->q['max']), 'step' => $int($this->q['step']),
            'unit' => $this->q['unit'] ?: null, 'min_label' => $this->q['min_label'] ?: null, 'max_label' => $this->q['max_label'] ?: null,
            'max_choices' => $int($this->q['max_choices']), 'required' => (bool) $this->q['required'], 'sensitivity' => $this->q['sensitivity'],
            'visibility' => $this->q['visibility'], 'importance' => (int) $this->q['importance'], 'weight' => (int) $this->q['weight'],
            'dealbreaker' => (bool) $this->q['dealbreaker'], 'complementary' => $this->q['complementary'] ?: null,
            'options' => $type?->hasOptions() ? array_map(fn ($o) => [$o['value'], $o['label'], $o['ordinal'] === '' ? null : (int) $o['ordinal'], $o['description'] ?: null], $this->options) : [],
            'rules' => $rules, 'affects_score' => $rules !== [], 'strategy' => $rules === [] ? 'none' : $rules[0][0],
        ];
        // Domain lookup by id, not key.
        unset($spec['domain']);

        if ($this->editingQuestionId) {
            $version = $authoring->reviseQuestion($draft, Question::findOrFail($this->editingQuestionId), $spec);
            $this->notice = 'پرسش ذخیره شد (نسخهٔ '.fa_num($version->version).' از این پرسش).';
        } else {
            $authoring->addQuestion($draft, $spec, Auth::user());
            $this->notice = 'پرسش تازه به پیش‌نویس افزوده شد.';
        }
        $this->showQuestion = false;
    }

    // ---- Conditions ---------------------------------------------------------------------

    public function editConditions(int $questionVersionId): void
    {
        $draft = $this->draft();
        $this->conditionTarget = $questionVersionId;
        $this->conditions = QuestionCondition::where(['questionnaire_version_id' => $draft->id, 'question_version_id' => $questionVersionId])
            ->orderBy('group_no')->orderBy('id')->get()
            ->map(fn ($c) => ['group' => (string) $c->group_no, 'key' => $c->depends_on_question_key, 'facet' => $c->facet, 'operator' => $c->operator,
                'value' => is_array($c->value) ? implode(',', $c->value) : (string) $c->value])->all();
        $this->resetValidation();
        $this->showConditions = true;
    }

    public function addCondition(): void
    {
        $this->conditions[] = ['group' => '1', 'key' => '', 'facet' => 'self', 'operator' => 'in', 'value' => ''];
    }

    public function removeCondition(int $index): void
    {
        unset($this->conditions[$index]);
        $this->conditions = array_values($this->conditions);
    }

    public function saveConditions(QuestionnaireAuthoring $authoring): void
    {
        $this->validate([
            'conditions.*.group' => ['required', 'integer', 'between:1,9'],
            'conditions.*.key' => ['required', Rule::exists('questions', 'key')],
            'conditions.*.facet' => ['required', Rule::in(Facet::VALUE_FACETS)],
            'conditions.*.operator' => ['required', Rule::in(array_keys(QuestionCondition::OPERATORS))],
            'conditions.*.value' => ['nullable', 'string', 'max:300'],
        ], [], ['conditions.*.key' => 'پرسش', 'conditions.*.operator' => 'شرط']);

        $groups = [];
        foreach ($this->conditions as $c) {
            $value = match ($c['operator']) {
                'in', 'not_in' => array_values(array_filter(array_map('trim', explode(',', $c['value'])), 'strlen')),
                'gte', 'lte' => (int) $c['value'],
                'answered', 'not_answered' => null,
                default => trim($c['value']),
            };
            $groups[(int) $c['group']][] = ['key' => $c['key'], 'facet' => $c['facet'], 'operator' => $c['operator'], 'value' => $value];
        }
        ksort($groups);
        $authoring->setConditions($this->draft(), (int) $this->conditionTarget, array_values($groups));
        $this->showConditions = false;
        $this->notice = 'شرط‌های نمایش ذخیره شد.';
    }

    /**
     * Availability: without rows a published questionnaire is offered to every member; each row
     * offers it to an audience, optionally within a date window and as required.
     */
    public function addAssignment(AuditLogger $audit): void
    {
        $questionnaire = $this->questionnaire();
        abort_if($questionnaire->isBasic(), 422);
        $this->validate([
            'assign.audience' => ['required', Rule::in(array_keys(QuestionnaireAssignment::AUDIENCES))],
            'assign.member' => ['nullable', 'string', 'max:40', Rule::requiredIf(($this->assign['audience'] ?? '') === 'manual')],
            'assign.from' => ['nullable', 'string', 'max:10'],
            'assign.until' => ['nullable', 'string', 'max:10'],
            'assign.required' => ['boolean'],
        ], [], ['assign.audience' => 'مخاطب', 'assign.member' => 'عضو', 'assign.from' => 'از تاریخ', 'assign.until' => 'تا تاریخ']);

        $userId = null;
        if ($this->assign['audience'] === 'manual') {
            $input = Digits::toLatin(trim((string) $this->assign['member']));
            $member = User::role('member')->where('mobile', Mobile::normalize($input))->first();
            if ($member === null) {
                throw ValidationException::withMessages(['assign.member' => 'عضوی با این شماره موبایل پیدا نشد.']);
            }
            $userId = $member->id;
        }
        $dates = [];
        foreach (['from' => 'available_from', 'until' => 'available_until'] as $field => $column) {
            $value = trim(Digits::toLatin((string) ($this->assign[$field] ?? '')));
            $dates[$column] = $value === '' ? null : Jalali::parseDate($value);
            if ($value !== '' && $dates[$column] === null) {
                throw ValidationException::withMessages(["assign.{$field}" => 'تاریخ را به شکل ۱۴۰۵/۰۱/۱۵ وارد کنید.']);
            }
        }
        if ($dates['available_from'] && $dates['available_until'] && $dates['available_until']->lt($dates['available_from'])) {
            throw ValidationException::withMessages(['assign.until' => 'تاریخ پایان باید بعد از تاریخ شروع باشد.']);
        }

        $row = QuestionnaireAssignment::create([
            'questionnaire_id' => $questionnaire->id, 'audience' => $this->assign['audience'], 'user_id' => $userId,
            'is_required' => (bool) $this->assign['required'],
            'available_from' => $dates['available_from']?->startOfDay(), 'available_until' => $dates['available_until']?->endOfDay(),
        ]);
        $audit->log('questionnaire.assignment_added', $questionnaire, ['assignment' => $row->id, 'audience' => $row->audience, 'required' => $row->is_required], Auth::user());
        MemberQuestionnaires::bumpEpoch();
        $this->assign = ['audience' => 'all_members', 'member' => '', 'from' => '', 'until' => '', 'required' => false];
        $this->notice = 'دسترسی اعضا به‌روز شد.';
    }

    public function removeAssignment(int $id, AuditLogger $audit): void
    {
        $row = QuestionnaireAssignment::where('questionnaire_id', $this->questionnaireId)->findOrFail($id);
        $row->delete();
        $audit->log('questionnaire.assignment_removed', $this->questionnaire(), ['assignment' => $id, 'audience' => $row->audience], Auth::user());
        MemberQuestionnaires::bumpEpoch();
        $this->notice = 'دسترسی اعضا به‌روز شد.';
    }

    public function render(QuestionnaireAuthoring $authoring)
    {
        $questionnaire = $this->questionnaire();
        $version = $this->version();
        $items = $version ? $version->items()->with(['questionVersion.question.domain', 'questionVersion.rules', 'subdomain'])->get() : collect();
        $conditionCounts = $version ? QuestionCondition::where('questionnaire_version_id', $version->id)->get()->groupBy('question_version_id')->map->count() : collect();

        return view('admin.questionnaires.edit', [
            'questionnaire' => $questionnaire,
            'version' => $version,
            'versions' => $questionnaire->versions()->get(),
            'items' => $items,
            'conditionCounts' => $conditionCounts,
            'assignments' => QuestionnaireAssignment::with('user:id,first_name,last_name,mobile')->where('questionnaire_id', $questionnaire->id)->orderBy('id')->get(),
            'audiences' => QuestionnaireAssignment::AUDIENCES,
            'frozen' => $items->mapWithKeys(fn ($i) => [$i->question_version_id => FrozenGuard::questionVersionIsFrozen($i->question_version_id)]),
            'problems' => $version?->isDraft() ? $authoring->problems($version) : [],
            'domains' => QuestionnaireDomain::with('subdomains')->ordered()->get(),
            'types' => QuestionType::cases(), 'facets' => Facet::cases(), 'strategies' => MatchStrategy::cases(), 'methods' => MatchMethod::cases(),
            'sensitivities' => Sensitivity::cases(), 'visibilities' => Visibility::cases(), 'operators' => QuestionCondition::OPERATORS,
        ])->title($questionnaire->title);
    }
}
