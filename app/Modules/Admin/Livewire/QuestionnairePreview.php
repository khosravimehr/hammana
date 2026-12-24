<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Questionnaires\Models\Questionnaire;
use App\Modules\Questionnaires\Models\QuestionnaireVersion;
use App\Modules\Questionnaires\Services\AnswerValidator;
use App\Modules\Questionnaires\Services\MemberBank;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** A questionnaire version exactly as members see it (inputs disabled; conditions listed). */
#[Layout('components.layouts.admin')]
class QuestionnairePreview extends Component
{
    #[Locked]
    public int $questionnaireId;

    #[Url(as: 'v')]
    public ?int $versionId = null;

    /** Form values the shared member partial reads (all empty). */
    public array $answers = [];

    public array $saved = [];

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('questionnaires.manage'), 403);
    }

    public function mount(Questionnaire $questionnaire): void
    {
        $this->questionnaireId = $questionnaire->id;
    }

    public function render(MemberBank $bank, AnswerValidator $validator)
    {
        $questionnaire = Questionnaire::findOrFail($this->questionnaireId);
        $version = $this->versionId
            ? QuestionnaireVersion::where('questionnaire_id', $questionnaire->id)->findOrFail($this->versionId)
            : $questionnaire->versions()->first();
        abort_if($version === null, 404);

        $items = [];
        foreach ($bank->items($version) as $item) {
            $slot = str_replace('.', '__', $item['key']);
            $this->answers[$slot] ??= $validator->formValues($item['version'], null);
            $items[] = $item + [
                'slot' => $slot, 'answered' => false, 'reconfirm' => false, 'shared' => false, 'stored' => false, 'needs_consent' => false,
                'dealbreaker' => $item['version']->dealbreaker_allowed && (bool) $item['version']->question->domain?->hard_constraints_allowed,
                'domain' => $item['version']->question->domain,
            ];
        }

        return view('admin.questionnaires.preview', compact('questionnaire', 'version', 'items'))->title('پیش‌نمایش '.$questionnaire->title);
    }
}
