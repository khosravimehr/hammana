<?php

namespace App\Modules\Counseling\Livewire\Center;

use App\Modules\Counseling\Enums\ConsultationMethod;
use App\Modules\Counseling\Livewire\Concerns\WorksInCenter;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Models\CounselorAvailability;
use App\Modules\Counseling\Models\CounselorScheduleException;
use App\Modules\Counseling\Services\AvailabilityService;
use App\Modules\Counseling\Services\CounselorRegistry;
use App\Modules\Counseling\Services\ScheduleService;
use App\Modules\Counseling\Support\CounselingCatalog;
use App\Support\Iran\Digits;
use App\Support\Iran\Jalali;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One counselor's consultation methods (in person / online), weekly working hours and dated
 * exceptions (leave, absence, extra hours), with a preview of the slots members will see.
 * Open to every user of the center, including reception staff, and to admins.
 */
class CounselorSchedule extends Component
{
    use WorksInCenter;

    #[Locked]
    public int $counselorId;

    /** @var array<string, array> method value => form */
    public array $methods = [];

    public array $interval = ['weekday' => '0', 'starts_at' => '09:00', 'ends_at' => '13:00', 'methods' => ['in_person'], 'from' => '', 'until' => ''];

    public array $exception = ['kind' => 'closed', 'from_date' => '', 'from_time' => '', 'to_date' => '', 'to_time' => '', 'methods' => [], 'reason' => ''];

    public string $previewMethod = 'in_person';

    public ?string $notice = null;

    protected function centerLevel(): string
    {
        return 'any';
    }

    public function mount(int $counselor): void
    {
        if (request()->routeIs('admin.*')) {
            $this->enterAdminMode(Counselor::findOrFail($counselor)->counseling_center_id);
        }
        $this->counselorId = $counselor;
        $this->fillMethods();
    }

    private function counselor(): Counselor
    {
        return app(CounselorRegistry::class)->find($this->center(), $this->counselorId);
    }

    public function saveMethod(string $method, ScheduleService $schedule): void
    {
        $m = ConsultationMethod::from($method);
        $data = $this->methods[$method] ?? [];
        $data['fee_toman'] = ($data['fee_toman'] ?? '') === '' ? null : Digits::toLatin((string) $data['fee_toman']);
        try {
            $schedule->saveMethod($this->counselor(), $m, $data, Auth::user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError("methods.{$method}.{$key}", $messages[0]);
            }

            return;
        }
        $this->resetErrorBag();
        $this->fillMethods();
        $this->notice = 'تنظیمات '.$m->label().' ذخیره شد.';
    }

    public function addInterval(ScheduleService $schedule): void
    {
        $data = [
            'weekday' => (int) $this->interval['weekday'],
            'starts_at' => Digits::toLatin($this->interval['starts_at']), 'ends_at' => Digits::toLatin($this->interval['ends_at']),
            'methods' => $this->interval['methods'] ?? [],
            'effective_from' => $this->jalali('from'), 'effective_until' => $this->jalali('until'),
        ];
        if ($data['effective_from'] === false || $data['effective_until'] === false) {
            return;
        }
        try {
            $schedule->addAvailability($this->counselor(), $data, Auth::user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError('interval.'.str_replace(['effective_from', 'effective_until'], ['from', 'until'], $key), $messages[0]);
            }

            return;
        }
        $this->resetErrorBag();
        $this->interval['from'] = $this->interval['until'] = '';
        $this->notice = 'بازه کاری افزوده شد.';
    }

    public function removeInterval(int $id, ScheduleService $schedule): void
    {
        $schedule->removeAvailability($this->counselor(), $id, Auth::user());
    }

    public function addException(ScheduleService $schedule): void
    {
        $e = $this->exception;
        $from = Jalali::parseDate($e['from_date']);
        $to = Jalali::parseDate($e['to_date'] ?: $e['from_date']);
        if ($from === null || $to === null) {
            $this->addError('exception.from_date', 'تاریخ را به شکل ۱۴۰۵/۰۲/۱۵ وارد کنید.');

            return;
        }
        $fromTime = Digits::toLatin($e['from_time'] ?: '00:00');
        $toTime = Digits::toLatin($e['to_time'] ?: '23:59');
        if (! preg_match('/^\d{2}:\d{2}$/', $fromTime) || ! preg_match('/^\d{2}:\d{2}$/', $toTime)) {
            $this->addError('exception.from_time', 'ساعت را به شکل ۰۹:۳۰ وارد کنید.');

            return;
        }
        try {
            $schedule->addException($this->center(), $this->counselor(), [
                'kind' => $e['kind'], 'starts_at' => $from->setTimeFromTimeString($fromTime)->toDateTimeString(),
                'ends_at' => $to->setTimeFromTimeString($toTime)->toDateTimeString(), 'methods' => $e['methods'] ?? [], 'reason' => $e['reason'] ?: null,
            ], Auth::user());
        } catch (\Illuminate\Validation\ValidationException $ex) {
            foreach ($ex->errors() as $key => $messages) {
                $this->addError('exception.'.($key === 'ends_at' || $key === 'starts_at' ? 'from_date' : $key), $messages[0]);
            }

            return;
        }
        $this->resetErrorBag();
        $this->exception = ['kind' => 'closed', 'from_date' => '', 'from_time' => '', 'to_date' => '', 'to_time' => '', 'methods' => [], 'reason' => ''];
        $this->notice = 'تغییر برنامه ثبت شد.';
    }

    public function removeException(int $id, ScheduleService $schedule): void
    {
        $exception = CounselorScheduleException::where('counselor_id', $this->counselorId)->findOrFail($id);
        $schedule->removeException($this->center(), $exception->id, Auth::user());
    }

    public function render(AvailabilityService $availability)
    {
        $counselor = $this->counselor()->load(['methods', 'availabilities']);
        $offered = ConsultationMethod::offered();
        $preview = ConsultationMethod::tryFrom($this->previewMethod) ?? ConsultationMethod::InPerson;

        return view('counseling.center.schedule', [
            'counselor' => $counselor,
            'offered' => $offered,
            'providers' => CounselingCatalog::ONLINE_PROVIDERS,
            'weekdays' => CounselorAvailability::WEEKDAYS,
            'exceptions' => CounselorScheduleException::where('counseling_center_id', $counselor->counseling_center_id)
                ->where(fn ($q) => $q->where('counselor_id', $counselor->id)->orWhereNull('counselor_id'))
                ->where('ends_at', '>=', now())->orderBy('starts_at')->get(),
            'preview' => array_slice($availability->days($counselor, $preview, 14), 0, 7, true),
            'bookable' => $counselor->isBookable(),
            'backUrl' => $this->adminMode ? route('admin.counseling.counselor', $counselor) : route('center.counselors'),
        ])->layout($this->panelLayout(), ['title' => 'برنامه کاری '.$counselor->fullName()]);
    }

    /** @return string|null|false date string, null when empty, false on a parse error (error added) */
    private function jalali(string $key): string|null|false
    {
        $value = trim($this->interval[$key] ?? '');
        if ($value === '') {
            return null;
        }
        $date = Jalali::parseDate($value);
        if ($date === null) {
            $this->addError('interval.'.$key, 'تاریخ را به شکل ۱۴۰۵/۰۲/۱۵ وارد کنید.');

            return false;
        }

        return $date->toDateString();
    }

    private function fillMethods(): void
    {
        $counselor = $this->counselor()->load('methods');
        foreach (ConsultationMethod::cases() as $m) {
            $row = $counselor->method($m);
            $this->methods[$m->value] = [
                'is_enabled' => (bool) $row?->is_enabled,
                'session_minutes' => (string) ($row->session_minutes ?? setting('counseling.default_session_minutes')),
                'buffer_minutes' => (string) ($row->buffer_minutes ?? setting('counseling.default_buffer_minutes')),
                'location_mode' => $row->location_mode ?? 'center',
                'location_address' => $row->location_address ?? '',
                'online_provider' => $row->online_provider ?? 'link',
                'meeting_link' => $row?->meeting_link ?? '',
                'fee_toman' => $row?->fee_rial !== null ? (string) intdiv($row->fee_rial, 10) : '',
            ];
        }
    }
}
