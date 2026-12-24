<?php

namespace App\Modules\Questionnaires\Livewire;

use App\Modules\Questionnaires\Enums\Facet;
use App\Modules\Questionnaires\Models\Questionnaire;
use App\Modules\Questionnaires\Services\MemberBank;
use App\Modules\Questionnaires\Services\MemberQuestionnaires;
use App\Modules\Questionnaires\Services\ProgressService;
use App\Modules\Questionnaires\Support\ConditionEvaluator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Read-only review of the signed-in member's own answers to one questionnaire, page by page,
 * with what they said about themselves kept apart from what they expect of a future spouse.
 * Only ever reads Auth::user()'s answers; nothing here identifies or reaches another member.
 */
#[Layout('components.layouts.app')]
class QuestionnaireReview extends Component
{
    #[Locked]
    public int $questionnaireId;

    #[Locked]
    public int $versionId;

    public function mount(Questionnaire $questionnaire, MemberBank $bank): void
    {
        $version = $bank->offered(Auth::user())->first(fn ($v) => $v->questionnaire_id === $questionnaire->id);
        abort_if($version === null, 404);
        $this->questionnaireId = $questionnaire->id;
        $this->versionId = $version->id;
    }

    public function render(MemberBank $bank, ProgressService $progress)
    {
        $user = Auth::user();
        $version = $bank->offered($user)->firstWhere('id', $this->versionId);
        abort_if($version === null, 404);
        $answers = $bank->answers($user);
        $payloads = array_map(fn ($a) => $a['payload'], $answers);

        $pages = [];
        foreach ($bank->items($version) as $item) {
            if (! ConditionEvaluator::visible($item['conditions'], $payloads)) {
                continue;
            }
            $page = MemberBank::pageOf($version, $item);
            $pages[$page['key']] ??= ['title' => $page['title'], 'questions' => []];
            $pages[$page['key']]['questions'][] = $this->row($item, $answers[$item['key']] ?? null);
        }
        $pages = array_values($pages);
        foreach ($pages as $i => $page) {
            $pages[$i]['number'] = $i + 1;
        }
        $p = $progress->refresh($user, $version, $answers);

        return view('questionnaires.review', [
            'questionnaire' => $version->questionnaire, 'pages' => $pages, 'progress' => $p,
            'statusLabel' => MemberQuestionnaires::statusLabel($p->status),
        ])->title('مرور پاسخ‌ها: '.$version->questionnaire->title);
    }

    /** One question as the member sees their own answer. */
    private function row(array $item, ?array $answer): array
    {
        $v = $item['version'];
        $payload = $answer['payload'] ?? [];
        $about = $expect = [];
        foreach ($v->valueFacets() as $facet) {
            $value = $payload[$facet->value] ?? null;
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            $line = ['label' => $v->facetPrompt($facet), 'value' => $v->display($value, $facet)];
            if ($facet === Facet::Expectation) {
                $expect[] = $line;
            } else {
                $about[] = $line;
            }
        }
        $levels = fn (array $map, $value) => $value === null ? null : ($map[(int) $value] ?? null);

        return [
            'title' => $v->title,
            'required' => $item['required'],
            'about' => $about,
            'expect' => $expect,
            'importance' => $levels(Facet::importanceLevels(true), $payload['importance'] ?? null),
            'flexibility' => $levels(Facet::flexibilityLevels(), $payload['flexibility'] ?? null),
            'confidence' => $levels(Facet::confidenceLevels(), $payload['confidence'] ?? null),
            'undecided' => (bool) ($payload['undecided'] ?? false),
            'declined' => (bool) ($payload['declined'] ?? false),
            'explanation' => $payload['explanation'] ?? null,
            'answered' => $answer !== null && $answer['complete'],
            'reconfirm' => (bool) ($answer['needs_reconfirmation'] ?? false),
            'answered_at' => $answer ? $answer['model']->answered_at : null,
            'sensitive' => $v->sensitivity->value === 'high',
        ];
    }
}
