<?php

namespace App\Modules\Counseling\Livewire\Member;

use App\Modules\Counseling\Enums\CaseTopic;
use App\Modules\Counseling\Enums\ConsultationMethod;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Services\AppointmentService;
use App\Modules\Counseling\Services\AvailabilityService;
use App\Modules\Counseling\Services\CounselingService;
use App\Modules\Counseling\Support\CounselingCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A counselor's public profile and booking: method → day → free slot → topic and note
 * (sharing profile data is optional) → request. The chosen slot is revalidated on the server.
 */
#[Layout('components.layouts.app')]
class CounselorBooking extends Component
{
    #[Locked]
    public int $counselorId;

    public string $method = '';

    public string $day = '';

    public string $slot = '';

    public string $topic = 'pre_marriage';

    public string $note = '';

    /** @var list<string> */
    public array $share = [];

    public ?string $error = null;

    public function mount(int $counselor): void
    {
        $c = $this->counselor($counselor);
        $this->counselorId = $c->id;
        $this->method = ($c->enabledMethods()[0] ?? ConsultationMethod::InPerson)->value;
    }

    private function counselor(?int $id = null): Counselor
    {
        $c = Counselor::bookable()->with(['center.city', 'methods'])->findOrFail($id ?? $this->counselorId);
        abort_if($c->enabledMethods() === [], 404);

        return $c;
    }

    public function updatedMethod(): void
    {
        $this->reset('day', 'slot', 'error');
    }

    public function pickDay(string $day): void
    {
        $this->day = $day;
        $this->reset('slot', 'error');
    }

    public function pickSlot(string $slot): void
    {
        $this->slot = $slot;
        $this->error = null;
    }

    public function book(AppointmentService $appointments)
    {
        $this->validate([
            'method' => ['required', Rule::enum(ConsultationMethod::class)],
            'slot' => ['required', 'date'],
            'topic' => ['required', Rule::enum(CaseTopic::class)],
            'note' => ['nullable', 'string', 'max:1000'],
            'share' => ['array'],
            'share.*' => [Rule::in(array_keys(CounselingService::SCOPES))],
        ], ['slot.required' => 'یک زمان آزاد را انتخاب کنید.'], ['topic' => 'موضوع', 'note' => 'توضیح']);

        try {
            $appointments->book(Auth::user(), $this->counselor(), ConsultationMethod::from($this->method), CarbonImmutable::parse($this->slot),
                CaseTopic::from($this->topic), $this->note, $this->share, shareContact: true);
        } catch (InvalidArgumentException $e) {
            $this->error = match ($e->getMessage()) {
                'slot' => 'این زمان همین حالا گرفته شد یا دیگر در دسترس نیست. لطفاً زمان دیگری انتخاب کنید.',
                'limit' => 'به سقف نوبت‌های فعال رسیده‌اید. پس از برگزاری یا لغو یکی از نوبت‌ها دوباره تلاش کنید.',
                'overlap' => 'در این زمان نوبت دیگری دارید.',
                default => 'رزرو با این مشاور در حال حاضر ممکن نیست.',
            };
            $this->slot = '';

            return null;
        }

        session()->flash('status', 'درخواست نوبت ثبت شد. پس از تأیید مرکز به شما اطلاع داده می‌شود.');

        return $this->redirect(route('counseling.appointments'));
    }

    public function render(AvailabilityService $availability)
    {
        $c = $this->counselor();
        $method = ConsultationMethod::tryFrom($this->method) ?? $c->enabledMethods()[0];
        $days = $availability->days($c, $method);
        if ($this->day === '' || ! isset($days[$this->day])) {
            $this->day = (string) array_key_first($days);
        }
        $config = $c->method($method);

        return view('counseling.member.counselor', [
            'c' => $c,
            'methodEnum' => $method,
            'config' => $config,
            'days' => $days,
            'slots' => $days[$this->day] ?? [],
            'topics' => collect(CaseTopic::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all(),
            'scopes' => CounselingService::SCOPES,
            'specialties' => CounselingCatalog::SPECIALTIES,
            'languages' => CounselingCatalog::LANGUAGES,
            'degrees' => CounselingCatalog::DEGREES,
        ])->title($c->displayName());
    }
}
