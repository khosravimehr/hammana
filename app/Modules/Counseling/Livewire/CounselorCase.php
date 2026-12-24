<?php

namespace App\Modules\Counseling\Livewire;

use App\Modules\Counseling\Models\CounselingCase;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Services\CounselingService;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Questionnaires\Services\AnswerPresenter;
use App\Modules\Counseling\Enums\ConsultationMethod;
use App\Modules\Counseling\Services\AppointmentService;
use App\Modules\Counseling\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One case for its counselor / center manager. Every request re-checks access and consent. */
#[Layout('components.layouts.app')]
class CounselorCase extends Component
{
    #[Locked]
    public int $caseId;

    public string $assignTo = '';

    public string $declineReason = '';

    public string $mode = 'in_person';

    public string $note = '';

    public string $completionNote = '';

    #[Locked]
    public ?string $notice = null;

    #[Locked]
    public string $noticeTone = 'success';

    public function mount(CounselingCase $case): void
    {
        $this->caseId = $case->id;
        $this->case();
    }

    public function accept(CounselingService $s): void
    {
        $this->run(fn () => $s->accept($this->case(), Auth::user(), (int) $this->assignTo), 'پرونده پذیرفته و به مشاور سپرده شد.');
    }

    public function decline(CounselingService $s): void
    {
        $this->validate(['declineReason' => ['required', 'string', 'min:3', 'max:500']], ['declineReason.required' => 'دلیل را بنویسید.']);
        $this->run(fn () => $s->decline($this->case(), Auth::user(), $this->declineReason), 'درخواست رد شد و به عضو اطلاع داده شد.');
    }

    /** Books a free slot of the case's counselor for the member (confirmed directly). */
    public function scheduleAt(string $start, AppointmentService $appointments): void
    {
        $method = ConsultationMethod::tryFrom($this->mode) ?? ConsultationMethod::InPerson;
        $this->run(fn () => $appointments->scheduleForCase($this->case(), Auth::user(), $method, CarbonImmutable::parse($start)), 'زمان جلسه ثبت و به عضو اطلاع داده شد.');
    }

    public function complete(CounselingService $s): void
    {
        $this->run(fn () => $s->complete($this->case(), Auth::user(), $this->completionNote), 'پرونده پایان یافت.');
    }

    public function addNote(CounselingService $s): void
    {
        $this->validate(['note' => ['required', 'string', 'max:5000']], ['note.required' => 'متن یادداشت را بنویسید.']);
        $this->run(fn () => $s->addNote($this->case(), Auth::user(), $this->note), 'یادداشت ذخیره شد.');
        $this->note = '';
    }

    public function render(CounselingService $counseling, AvailabilityService $availability)
    {
        $case = $this->case()->load(['member', 'center', 'counselor.methods', 'activeConsent', 'notes.author', 'appointments']);
        $consent = $case->activeConsent;
        $manager = $counseling->managesCenterOf(Auth::user(), $case);
        $methods = $case->counselor?->isBookable() ? $case->counselor->enabledMethods() : [];
        $method = ConsultationMethod::tryFrom($this->mode);
        if (! in_array($method, $methods, true)) {
            $method = $methods[0] ?? null;
            $this->mode = $method?->value ?? 'in_person';
        }

        return view('counseling.case', [
            'case' => $case,
            'profile' => $consent?->covers('profile') ? MemberProfile::with(['city'])->where('user_id', $case->member_id)->first() : null,
            'answers' => $consent?->covers('questionnaire')
                ? app(AnswerPresenter::class)->visibleTo($case->member_id, 'consented')
                : null,
            'manager' => $manager,
            'counselors' => $manager ? Counselor::bookable()->where('counseling_center_id', $case->counseling_center_id)->orderBy('last_name')->get() : collect(),
            'methods' => $methods,
            'slots' => $method && in_array($case->status->value, ['accepted', 'in_progress'], true) ? array_slice($availability->days($case->counselor, $method, 21), 0, 5, true) : [],
        ])->title('پرونده مشاوره #'.$case->id);
    }

    private function case(): CounselingCase
    {
        $case = CounselingCase::find($this->caseId);
        abort_if($case === null || ! app(CounselingService::class)->canAccess(Auth::user(), $case), 404);

        return $case;
    }

    private function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            [$this->notice, $this->noticeTone] = [$ok, 'success'];
        } catch (InvalidArgumentException|AuthorizationException) {
            [$this->notice, $this->noticeTone] = ['این کار در وضعیت فعلی پرونده ممکن نیست.', 'danger'];
        }
    }
}
