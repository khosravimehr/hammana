<?php

namespace App\Modules\Questionnaires\Livewire;

use App\Modules\Questionnaires\Enums\Facet;
use App\Modules\Questionnaires\Enums\QuestionType;
use App\Modules\Questionnaires\Enums\Sensitivity;
use App\Modules\Questionnaires\Enums\Visibility;
use App\Modules\Questionnaires\Models\Questionnaire;
use App\Modules\Questionnaires\Models\QuestionnaireDomain;
use App\Modules\Questionnaires\Models\QuestionnaireVersion;
use App\Modules\Questionnaires\Services\AnswerStore;
use App\Modules\Questionnaires\Services\AnswerValidator;
use App\Modules\Questionnaires\Services\ConsentService;
use App\Modules\Questionnaires\Services\MemberBank;
use App\Modules\Questionnaires\Services\ProgressService;
use App\Modules\Questionnaires\Support\ConditionEvaluator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * One questionnaire, page by page (one subdomain per page). Every answer is saved as soon as
 * it changes; conditional questions appear and disappear with the member's own answers;
 * sensitive domains ask for consent first. Members can leave and continue later.
 */
#[Layout('components.layouts.app')]
class QuestionnaireForm extends Component
{
    #[Locked]
    public int $questionnaireId;

    #[Locked]
    public int $versionId;

    #[Url(as: 'page')]
    public int $page = 1;

    /** @var array<string, array<string, mixed>> slot (question key with "." → "__") => facet form values */
    public array $answers = [];

    /** @var array<string, bool> */
    #[Locked]
    public array $saved = [];

    #[Locked]
    public ?string $notice = null;

    /** @var list<string> */
    #[Locked]
    public array $missingRequired = [];

    public function mount(Questionnaire $questionnaire, MemberBank $bank, AnswerValidator $validator): void
    {
        $version = $bank->offered(Auth::user())->first(fn ($v) => $v->questionnaire_id === $questionnaire->id);
        abort_if($version === null, 404);
        $this->questionnaireId = $questionnaire->id;
        $this->versionId = $version->id;

        $stored = $bank->answers(Auth::user());
        foreach ($bank->items($version) as $item) {
            $this->answers[self::slot($item['key'])] = $validator->formValues($item['version'], $stored[$item['key']]['payload'] ?? null);
        }

        // Continuing later: without an explicit page, open the first page with an unanswered question.
        if (! request()->query->has('page')) {
            foreach ($this->viewData()['pages'] as $i => $p) {
                if (collect($p['items'])->contains(fn ($item) => ! $item['answered'])) {
                    $this->page = $i + 1;
                    break;
                }
            }
        }
    }

    public static function slot(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    public function updatedAnswers(mixed $value, string $path): void
    {
        [$slot, $facet] = array_pad(explode('.', $path, 3), 2, null);
        if (in_array($facet, ['undecided', 'declined'], true) && $value) {
            $other = $facet === 'undecided' ? 'declined' : 'undecided';
            $this->answers[$slot][$other] = false;
        }
        $this->saveQuestion($slot);
    }

    public function saveQuestion(string $slot): void
    {
        $item = $this->item($slot);
        if ($item === null) {
            return;
        }
        $this->resetErrorBag("answers.{$slot}.*");

        try {
            $payload = app(AnswerValidator::class)->validate($item['version'], $this->answers[$slot] ?? [], $this->dealBreakerAllowed($item));
            app(AnswerStore::class)->save(Auth::user(), $item['version'], $payload);
            $this->saved[$slot] = true;
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError("answers.{$slot}.{$field}", $messages[0]);
            }
            $this->saved[$slot] = false;
        } catch (InvalidArgumentException $e) {
            $this->addError("answers.{$slot}.self", $e->getMessage() === 'consent_required' ? 'برای پاسخ به این پرسش، ابتدا رضایت دهید.' : 'ذخیره نشد.');
        }
    }

    public function clearAnswer(string $slot): void
    {
        $item = $this->item($slot);
        if ($item === null) {
            return;
        }
        app(AnswerStore::class)->save(Auth::user(), $item['version'], null);
        $this->answers[$slot] = app(AnswerValidator::class)->formValues($item['version'], null);
        $this->saved[$slot] = false;
        $this->resetErrorBag();
    }

    /** Confirms an answer given under an older meaning of the question. */
    public function confirmAnswer(string $slot): void
    {
        $this->saveQuestion($slot);
    }

    public function moveRank(string $slot, int $index, int $direction): void
    {
        $item = $this->item($slot);
        if ($item === null) {
            return;
        }
        $facet = $item['version']->primary_facet;
        $list = array_values((array) ($this->answers[$slot][$facet] ?? []));
        $target = $index + ($direction < 0 ? -1 : 1);
        if (! isset($list[$index], $list[$target])) {
            return;
        }
        [$list[$index], $list[$target]] = [$list[$target], $list[$index]];
        $this->answers[$slot][$facet] = $list;
        $this->saveQuestion($slot);
    }

    public function toggleShare(string $slot): void
    {
        $item = $this->item($slot);
        $answer = app(MemberBank::class)->answers(Auth::user())[$item['key']] ?? null;
        if ($item === null || $answer === null || $item['version']->visibility !== Visibility::Shareable) {
            return;
        }
        app(AnswerStore::class)->setShared(Auth::user(), $item['version']->question, ! $answer['shared']);
    }

    public function grantConsent(int $domainId): void
    {
        $domain = QuestionnaireDomain::findOrFail($domainId);
        app(ConsentService::class)->grant(Auth::user(), $domain);
        $this->notice = null;
    }

    public function goTo(int $page): void
    {
        $changed = max(1, $page) !== $this->page;
        $this->page = max(1, $page);
        $this->missingRequired = [];
        if ($changed) {
            // The new page starts at its first question: the browser scrolls back to the top.
            $this->dispatch('questionnaire-page-changed');
        }
    }

    public function finish(): void
    {
        $view = $this->viewData();
        $this->missingRequired = collect($view['visible'])->filter(fn ($i) => $i['required'] && ! $i['answered'])->map(fn ($i) => $i['version']->title)->values()->all();
        if ($this->missingRequired !== []) {
            return;
        }
        app(ProgressService::class)->refresh(Auth::user(), $this->version(), finished: true);
        session()->flash('status', 'پاسخ‌های شما ذخیره شد. هر زمان بخواهید می‌توانید آن‌ها را تغییر دهید.');
        $this->redirectRoute('questionnaires.index', navigate: false);
    }

    private function version(): QuestionnaireVersion
    {
        return QuestionnaireVersion::with('questionnaire.domain')->findOrFail($this->versionId);
    }

    private function item(string $slot): ?array
    {
        foreach (app(MemberBank::class)->items($this->version()) as $item) {
            if (self::slot($item['key']) === $slot) {
                return $item;
            }
        }

        return null;
    }

    /** A member may mark "non-negotiable" only where the question and its domain allow it. */
    private function dealBreakerAllowed(array $item): bool
    {
        return $item['version']->dealbreaker_allowed && (bool) $item['version']->question->domain?->hard_constraints_allowed;
    }

    private function viewData(): array
    {
        $user = Auth::user();
        $bank = app(MemberBank::class);
        $version = $this->version();
        $answers = $bank->answers($user);
        $payloads = array_map(fn ($a) => $a['payload'], $answers);
        $consents = app(ConsentService::class);

        $items = [];
        foreach ($bank->items($version) as $item) {
            $v = $item['version'];
            $domain = $v->question->domain;
            $answer = $answers[$item['key']] ?? null;
            $items[] = $item + [
                'slot' => self::slot($item['key']),
                'visible' => ConditionEvaluator::visible($item['conditions'], $payloads),
                'answered' => $answer !== null && $answer['complete'] && ! $answer['needs_reconfirmation'],
                'reconfirm' => $answer !== null && $answer['needs_reconfirmation'],
                'shared' => (bool) ($answer['shared'] ?? false),
                'stored' => $answer !== null,
                'dealbreaker' => $this->dealBreakerAllowed($item),
                'needs_consent' => $domain !== null && ($v->sensitivity === Sensitivity::High || $domain->isSensitive()) && ! $consents->has($user, $domain->id),
                'domain' => $domain,
                'group' => MemberBank::pageOf($version, $item)['key'],
                'group_title' => MemberBank::pageOf($version, $item)['title'],
            ];
        }

        // Pages follow the order in which groups first appear; empty pages (all hidden) are skipped.
        $pages = [];
        foreach ($items as $item) {
            if ($item['visible']) {
                $pages[$item['group']] ??= ['title' => $item['group_title'], 'items' => []];
                $pages[$item['group']]['items'][] = $item;
            }
        }
        $pages = array_values($pages);
        $page = min(max(1, $this->page), max(1, count($pages)));
        $visible = array_values(array_filter($items, fn ($i) => $i['visible']));
        $domain = $version->questionnaire->domain;

        return [
            'questionnaire' => $version->questionnaire, 'version' => $version, 'pages' => $pages, 'pageNumber' => $page,
            'current' => $pages[$page - 1] ?? ['title' => '', 'items' => []], 'visible' => $visible,
            'answeredCount' => count(array_filter($visible, fn ($i) => $i['answered'])),
            'domain' => $domain,
            'domainConsentNeeded' => $domain !== null && $domain->isSensitive() && ! $consents->has($user, $domain->id),
            'types' => QuestionType::class, 'facet' => Facet::class,
        ];
    }

    public function render()
    {
        $data = $this->viewData();

        return view('questionnaires.form', $data)->title($data['questionnaire']->title);
    }
}
