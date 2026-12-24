<?php

namespace App\Modules\Questionnaires\Livewire;

use App\Modules\Questionnaires\Models\QuestionnaireDomain;
use App\Modules\Questionnaires\Services\AnswerStore;
use App\Modules\Questionnaires\Services\ConsentService;
use App\Modules\Questionnaires\Services\MemberQuestionnaires;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * «پرسشنامه‌های من»: every questionnaire offered to the member with its progress, status and
 * last update; reminders (new, unfinished, required, reconfirm); the member's own readiness
 * for compatibility analysis and the results with people they were introduced to.
 */
#[Layout('components.layouts.app')]
#[Title('پرسشنامه‌های من')]
class QuestionnaireList extends Component
{
    #[Locked]
    public ?string $notice = null;

    /** Withdraws consent for a sensitive domain: its answers and their history are deleted. */
    public function revokeConsent(int $domainId, ConsentService $consents, AnswerStore $answers): void
    {
        $domain = QuestionnaireDomain::findOrFail($domainId);
        if (! $consents->has(Auth::user(), $domain->id)) {
            return;
        }
        $deleted = $consents->revoke(Auth::user(), $domain, $answers);
        $this->notice = "رضایت برای «{$domain->title}» پس گرفته شد و ".fa_num($deleted).' پاسخ این بخش حذف شد.';
    }

    public function render(MemberQuestionnaires $questionnaires)
    {
        $user = Auth::user();
        $overview = $questionnaires->overview($user);
        $analysis = $questionnaires->analysis($user, $overview['cards']);
        // What is listed now is no longer "new" on the next visit (this visit still shows it).
        $questionnaires->markSeen($user);

        $cards = collect($overview['cards']);

        return view('questionnaires.index', $overview + [
            'basic' => $cards->first(fn ($c) => $c['questionnaire']->isBasic()),
            'domains' => $cards->reject(fn ($c) => $c['questionnaire']->isBasic())->values(),
            'analysis' => $analysis,
        ]);
    }
}
