<?php

namespace App\Modules\Counseling\Livewire\Center;

use App\Modules\Counseling\Livewire\Concerns\WorksInCenter;
use App\Modules\Counseling\Models\CounselorScheduleException;
use App\Modules\Counseling\Services\ScheduleService;
use App\Support\Iran\Digits;
use App\Support\Iran\Jalali;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Center-wide closures (official holidays, closing days): no counselor of the center gets slots then. */
#[Layout('components.layouts.app')]
#[Title('تعطیلات مرکز')]
class Holidays extends Component
{
    use WorksInCenter;

    public string $from_date = '';

    public string $to_date = '';

    public string $reason = '';

    protected function centerLevel(): string
    {
        return 'any';
    }

    public function add(ScheduleService $schedule): void
    {
        $from = Jalali::parseDate($this->from_date);
        $to = Jalali::parseDate($this->to_date ?: $this->from_date);
        if ($from === null || $to === null) {
            $this->addError('from_date', 'تاریخ را به شکل ۱۴۰۵/۰۱/۰۱ وارد کنید.');

            return;
        }
        try {
            $schedule->addException($this->center(), null, [
                'kind' => 'closed', 'starts_at' => $from->startOfDay()->toDateTimeString(), 'ends_at' => $to->endOfDay()->toDateTimeString(),
                'reason' => trim(Digits::toLatin($this->reason)) ?: null,
            ], Auth::user());
        } catch (ValidationException $e) {
            $this->addError('from_date', collect($e->errors())->flatten()->first());

            return;
        }
        $this->reset('from_date', 'to_date', 'reason');
    }

    public function remove(int $id, ScheduleService $schedule): void
    {
        $schedule->removeException($this->center(), $id, Auth::user());
    }

    public function render()
    {
        return view('counseling.center.holidays', [
            'holidays' => CounselorScheduleException::where('counseling_center_id', $this->center()->id)->whereNull('counselor_id')
                ->where('ends_at', '>=', now())->orderBy('starts_at')->get(),
        ]);
    }
}
