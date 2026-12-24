<?php

namespace App\Modules\Counseling\Livewire\Member;

use App\Modules\Counseling\Enums\AppointmentStatus as A;
use App\Modules\Counseling\Models\CounselingAppointment;
use App\Modules\Counseling\Models\CounselingCase;
use App\Modules\Counseling\Services\AppointmentService;
use App\Modules\Counseling\Services\CounselingService;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The member's own appointments and counseling cases (consent and sharing). Never anyone else's. */
#[Layout('components.layouts.app')]
#[Title('نوبت‌ها و پرونده‌های مشاوره من')]
class MyAppointments extends Component
{
    public bool $showCancel = false;

    #[Locked]
    public ?int $cancelId = null;

    public string $reason = '';

    /** @var array<int, list<string>> consent scope per awaiting case */
    public array $consentScope = [];

    #[Locked]
    public ?string $notice = null;

    private function mine(int $id): CounselingAppointment
    {
        return CounselingAppointment::where('member_id', Auth::id())->findOrFail($id);
    }

    private function myCase(int $id): CounselingCase
    {
        return CounselingCase::where('member_id', Auth::id())->findOrFail($id);
    }

    public function setContactSharing(int $id, bool $share, AppointmentService $appointments): void
    {
        $appointments->setContactSharing(Auth::user(), $id, $share);
        $this->notice = $share ? 'شماره تماس شما برای هماهنگی این نوبت در اختیار مدیر مرکز قرار گرفت.' : 'نمایش شماره تماس شما برای این نوبت متوقف شد.';
    }

    public function askCancel(int $id): void
    {
        $this->cancelId = $this->mine($id)->id;
        $this->reason = '';
        $this->showCancel = true;
    }

    public function cancel(AppointmentService $appointments): void
    {
        $this->validate(['reason' => ['nullable', 'string', 'max:500']]);
        try {
            $appointments->cancelByMember($this->mine((int) $this->cancelId), Auth::user(), $this->reason);
            $this->notice = 'نوبت لغو شد.';
        } catch (InvalidArgumentException) {
            $this->notice = 'مهلت لغو این نوبت گذشته است؛ برای هماهنگی با مرکز تماس بگیرید.';
        }
        $this->showCancel = false;
    }

    public function giveConsent(int $caseId, CounselingService $counseling): void
    {
        try {
            $counseling->consent($this->myCase($caseId), Auth::user(), $this->consentScope[$caseId] ?? []);
            $this->notice = 'رضایت شما ثبت شد و پرونده برای مرکز ارسال شد.';
        } catch (InvalidArgumentException) {
            $this->notice = 'دست‌کم یک بخش را برای اشتراک انتخاب کنید.';
        }
    }

    public function revoke(int $caseId, CounselingService $counseling): void
    {
        $counseling->revokeConsent($this->myCase($caseId), Auth::user());
        $this->notice = 'دسترسی مرکز به اطلاعات شما همین حالا قطع شد.';
    }

    public function render(AppointmentService $appointments)
    {
        $all = CounselingAppointment::with(['center.city', 'counselor'])->where('member_id', Auth::id())->orderByDesc('starts_at')->limit(100)->get();
        [$upcoming, $past] = $all->partition(fn ($a) => $a->status->isActive() && $a->ends_at->isFuture());

        return view('counseling.member.appointments', [
            'upcoming' => $upcoming->sortBy('starts_at'),
            'past' => $past,
            'service' => $appointments,
            'cases' => CounselingCase::with(['center', 'counselor', 'activeConsent'])->where('member_id', Auth::id())->latest('id')->get(),
            'scopes' => CounselingService::SCOPES,
            'cancelHours' => (int) setting('counseling.cancel_min_hours'),
        ]);
    }
}
