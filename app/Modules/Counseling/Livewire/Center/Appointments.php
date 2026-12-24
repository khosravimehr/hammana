<?php

namespace App\Modules\Counseling\Livewire\Center;

use App\Modules\Counseling\Enums\AppointmentStatus as A;
use App\Modules\Counseling\Livewire\Concerns\WorksInCenter;
use App\Modules\Counseling\Models\CounselingAppointment;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Services\AppointmentService;
use App\Modules\Counseling\Services\AvailabilityService;
use App\Support\Livewire\WithZaryabPagination;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Booking requests, upcoming sessions, a week calendar and history for the user's own center. */
#[Layout('components.layouts.app')]
#[Title('نوبت‌های مشاوره')]
class Appointments extends Component
{
    use WithZaryabPagination, WorksInCenter;

    #[Url]
    public string $tab = 'requests';

    #[Url]
    public string $counselor = '';

    #[Url]
    public int $week = 0;

    public bool $showReason = false;

    #[Locked]
    public ?int $actionId = null;

    #[Locked]
    public string $action = '';

    public string $reason = '';

    public bool $showMove = false;

    public string $moveDate = '';

    public ?string $notice = null;

    protected function centerLevel(): string
    {
        return 'any';
    }

    private function find(int $id): CounselingAppointment
    {
        return CounselingAppointment::with(['counselor', 'member', 'case'])->where('counseling_center_id', $this->center()->id)->findOrFail($id);
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['tab', 'counselor'], true)) {
            $this->resetPage();
        }
    }

    public function confirm(int $id, AppointmentService $appointments): void
    {
        $this->run(fn () => $appointments->confirm($this->find($id), Auth::user()), 'نوبت تأیید شد و به عضو اطلاع داده شد.');
    }

    public function complete(int $id, AppointmentService $appointments): void
    {
        $this->run(fn () => $appointments->complete($this->find($id), Auth::user()), 'جلسه برگزارشده ثبت شد.');
    }

    public function noShow(int $id, AppointmentService $appointments): void
    {
        $this->run(fn () => $appointments->noShow($this->find($id), Auth::user()), 'عدم حضور عضو ثبت شد.');
    }

    /** reject | cancel: asks for a reason first. */
    public function ask(int $id, string $action): void
    {
        $this->find($id);
        $this->actionId = $id;
        $this->action = in_array($action, ['reject', 'cancel'], true) ? $action : 'cancel';
        $this->reason = '';
        $this->resetValidation();
        $this->showReason = true;
    }

    public function decide(AppointmentService $appointments): void
    {
        $this->validate(['reason' => ['required', 'string', 'min:3', 'max:500']], [], ['reason' => 'دلیل']);
        $a = $this->find((int) $this->actionId);
        $this->run(fn () => $this->action === 'reject' ? $appointments->reject($a, Auth::user(), $this->reason) : $appointments->cancelByCenter($a, Auth::user(), $this->reason),
            $this->action === 'reject' ? 'درخواست رد شد.' : 'نوبت لغو شد و به عضو اطلاع داده شد.');
        $this->showReason = false;
    }

    public function openMove(int $id): void
    {
        $this->find($id);
        $this->actionId = $id;
        $this->moveDate = '';
        $this->showMove = true;
    }

    public function move(string $start, AppointmentService $appointments): void
    {
        $a = $this->find((int) $this->actionId);
        $this->run(fn () => $appointments->reschedule($a, Auth::user(), CarbonImmutable::parse($start)), 'زمان نوبت تغییر کرد و به عضو اطلاع داده شد.');
        $this->showMove = false;
    }

    private function run(\Closure $action, string $done): void
    {
        try {
            $action();
            $this->notice = $done;
        } catch (InvalidArgumentException $e) {
            $this->notice = match ($e->getMessage()) {
                'slot' => 'این زمان دیگر آزاد نیست؛ زمان دیگری انتخاب کنید.',
                'overlap' => 'عضو در این زمان نوبت دیگری دارد.',
                'counselor', 'method' => 'وضعیت مرکز، مشاور یا روش مشاوره اجازه ثبت این نوبت را نمی‌دهد.',
                'early' => 'این کار پس از شروع جلسه ممکن است.',
                'past' => 'زمان این نوبت گذشته است.',
                'reason' => 'دلیل را بنویسید.',
                default => 'این کار در وضعیت فعلی نوبت ممکن نیست.',
            };
        }
    }

    public function render(AvailabilityService $availability, AppointmentService $appointments)
    {
        $center = $this->center();
        $base = CounselingAppointment::with(['counselor', 'member', 'center'])->where('counseling_center_id', $center->id)
            ->when($this->counselor !== '', fn ($q) => $q->where('counselor_id', (int) $this->counselor));

        $weekStart = CarbonImmutable::today()->subDays(\App\Modules\Counseling\Models\CounselorAvailability::weekdayOf(CarbonImmutable::today()))->addWeeks($this->week);
        $list = match ($this->tab) {
            'upcoming' => (clone $base)->where('status', A::Confirmed->value)->where('ends_at', '>=', now())->orderBy('starts_at'),
            'past' => (clone $base)->where(fn ($q) => $q->whereIn('status', [A::Completed->value, A::NoShow->value, A::Cancelled->value, A::Rejected->value])
                ->orWhere(fn ($q) => $q->where('status', A::Confirmed->value)->where('ends_at', '<', now())))->orderByDesc('starts_at'),
            'calendar' => null,
            default => (clone $base)->where('status', A::Pending->value)->orderBy('starts_at'),
        };

        $moving = $this->showMove && $this->actionId ? $this->find($this->actionId) : null;

        return view('counseling.center.appointments', [
            'center' => $center,
            'appointments' => $list?->paginate(15),
            'appointmentService' => $appointments,
            'counselors' => Counselor::where('counseling_center_id', $center->id)->orderBy('last_name')->get()->mapWithKeys(fn ($c) => [$c->id => $c->displayName()])->all(),
            'weekStart' => $weekStart,
            'calendar' => $this->tab === 'calendar' ? (clone $base)->whereIn('status', [A::Pending->value, A::Confirmed->value, A::Completed->value, A::NoShow->value])
                ->where('starts_at', '>=', $weekStart)->where('starts_at', '<', $weekStart->addDays(7))->orderBy('starts_at')->get()->groupBy(fn ($a) => $a->starts_at->toDateString()) : collect(),
            'pendingCount' => CounselingAppointment::where(['counseling_center_id' => $center->id, 'status' => A::Pending->value])->count(),
            'moving' => $moving,
            'moveSlots' => $moving ? array_slice($availability->days($moving->counselor, $moving->method, null, $moving->id), 0, 10, true) : [],
        ]);
    }
}
