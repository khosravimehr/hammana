<?php

namespace App\Modules\Counseling\Livewire\Center;

use App\Modules\Counseling\Enums\ApprovalStatus;
use App\Modules\Counseling\Livewire\Concerns\HandlesDocuments;
use App\Modules\Counseling\Livewire\Concerns\WorksInCenter;
use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Services\CenterApplications;
use App\Modules\Counseling\Services\CounselingDocuments;
use App\Modules\Counseling\Support\CounselingCatalog;
use App\Modules\Members\Models\City;
use App\Modules\Members\Models\Province;
use App\Support\Iran\Digits;
use App\Support\Iran\Jalali;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The center application in steps (official data → contact and address → representative and
 * introduction → documents → review and submit). Each step is saved on its own, so an applicant
 * can stop and continue later. After approval the same form edits the public profile (official
 * fields stay locked). Admins use it for any center (WorksInCenter admin mode).
 */
class ApplicationForm extends Component
{
    use HandlesDocuments, WorksInCenter;

    private const STEPS = [
        1 => ['name', 'center_type', 'specialties', 'license_no', 'license_issuer', 'license_expires_on'],
        2 => ['phone', 'email', 'website', 'city_id', 'address', 'postal_code'],
        3 => ['representative_name', 'representative_position', 'representative_mobile', 'description'],
    ];

    #[Url]
    public int $step = 1;

    public array $form = [];

    public string $province_id = '';

    public string $expires = '';   // Jalali input

    /** @var TemporaryUploadedFile|null */
    public $logo = null;

    public ?string $notice = null;

    public function mount(?CounselingCenter $center = null): void
    {
        if ($center?->exists) {
            $this->enterAdminMode($center->id);
        }
        $this->step = max(1, min(5, $this->step));
        $this->fillFrom($this->center());
    }

    protected function documentOwner(): array
    {
        return [$this->center(), null];
    }

    public function updatedProvinceId(): void
    {
        $this->form['city_id'] = '';
    }

    public function goTo(int $step): void
    {
        $this->step = max(1, min(5, $step));
        $this->resetValidation();
    }

    /** Saves the current step. $next: validate it fully and move on; otherwise keep a draft. */
    public function save(bool $next = true): void
    {
        $applications = app(CenterApplications::class);
        $center = $this->center();
        $fields = self::STEPS[$this->step] ?? [];
        if ($fields === []) {
            $this->goTo($this->step + 1);

            return;
        }
        $this->form = array_map(fn ($v) => is_string($v) ? trim(Digits::toLatin($v)) : $v, $this->form);
        $this->form['license_expires_on'] = $this->expires === '' ? null : Jalali::parseDate($this->expires)?->toDateString();
        if ($this->expires !== '' && $this->form['license_expires_on'] === null) {
            $this->addError('expires', 'تاریخ را به شکل ۱۴۰۵/۰۶/۳۱ وارد کنید.');

            return;
        }

        $rules = array_intersect_key(CenterApplications::rules(), array_flip(array_merge($fields, $fields === self::STEPS[1] ? ['specialties.*'] : [])));
        if (! $next) {
            $rules = array_map(fn ($r) => array_map(fn ($x) => $x === 'required' ? 'nullable' : $x, $r), $rules);
        }
        $rules = collect($rules)->mapWithKeys(fn ($r, $k) => ['form.'.$k => $r])->all();
        $attributes = collect(CenterApplications::attributes())->mapWithKeys(fn ($v, $k) => ['form.'.$k => $v])->all();
        $data = $this->validate($rules, [], $attributes)['form'] ?? [];

        try {
            $applications->update($center, array_intersect_key($data + $this->form, array_flip($fields)), Auth::user());
        } catch (InvalidArgumentException) {
            $this->notice = 'درخواست در حال بررسی است؛ تا اعلام نتیجه نمی‌توانید آن را تغییر دهید.';

            return;
        }
        $this->fillFrom($center->refresh());
        $this->notice = 'ذخیره شد.';
        if ($next) {
            $this->goTo($this->step + 1);
        }
    }

    public function updatedLogo(CounselingDocuments $documents): void
    {
        $this->resetErrorBag('logo');
        if (! $this->logo instanceof TemporaryUploadedFile) {
            return;
        }
        try {
            $documents->setLogo($this->center(), $this->logo, Auth::user());
            $this->notice = 'نشان مرکز ذخیره شد.';
        } catch (InvalidArgumentException) {
            $this->addError('logo', 'فقط تصویر JPG، PNG یا WebP تا ۴ مگابایت پذیرفته می‌شود.');
        } finally {
            $this->logo->delete();
            $this->logo = null;
        }
    }

    public function submit(CenterApplications $applications): void
    {
        try {
            $applications->submit($this->center(), Auth::user());
            $this->notice = null;
            session()->flash('status', 'درخواست برای بررسی ارسال شد. نتیجه با پیامک و اعلان به شما خبر داده می‌شود.');
            $this->redirect($this->adminMode ? route('admin.counseling.center', $this->adminCenterId) : route('center.dashboard'), navigate: false);
        } catch (InvalidArgumentException $e) {
            $this->addError('submit', $e->getMessage() === 'incomplete' ? 'پیش از ارسال، موارد ناقص را کامل کنید.' : 'این درخواست در وضعیت فعلی قابل ارسال نیست.');
        }
    }

    public function render(CenterApplications $applications)
    {
        $center = $this->center()->load('events');
        $locked = ! $this->adminMode && ($center->status->isPending() || $center->status === ApprovalStatus::Suspended);
        $officialLocked = ! $this->adminMode && $center->status === ApprovalStatus::Approved;

        return view('counseling.center.application', [
            'center' => $center,
            'locked' => $locked,
            'officialLocked' => $officialLocked,
            'steps' => ['اطلاعات رسمی', 'تماس و نشانی', 'نماینده و معرفی', 'مدارک', 'بررسی و ارسال'],
            'types' => CounselingCatalog::CENTER_TYPES,
            'specialties' => CounselingCatalog::SPECIALTIES,
            'provinces' => Province::orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'cities' => $this->province_id !== '' ? City::where('province_id', (int) $this->province_id)->orderByDesc('is_capital')->orderBy('name')->get(['id', 'name']) : collect(),
            'documentRows' => $this->step === 4 ? $this->documentRows() : [],
            'missing' => $this->step === 5 ? $applications->missing($center) : [],
            'canSubmit' => $center->status->isEditable() && ($this->adminMode || ! $locked),
        ])->layout($this->panelLayout(), ['title' => $this->adminMode ? 'ویرایش مرکز مشاوره' : 'درخواست و پروفایل مرکز']);
    }

    private function fillFrom(CounselingCenter $center): void
    {
        $this->form = [
            'name' => $center->name, 'center_type' => $center->center_type ?? '', 'specialties' => $center->specialties ?? [],
            'license_no' => $center->license_no ?? '', 'license_issuer' => $center->license_issuer ?? '',
            'license_expires_on' => $center->license_expires_on?->toDateString(),
            'phone' => $center->phone ?? '', 'email' => $center->email ?? '', 'website' => $center->website ?? '',
            'city_id' => (string) ($center->city_id ?? ''), 'address' => $center->address ?? '', 'postal_code' => $center->postal_code ?? '',
            'representative_name' => $center->representative_name ?? '', 'representative_position' => $center->representative_position ?? '',
            'representative_mobile' => $center->representative_mobile ?? '', 'description' => $center->description ?? '',
        ];
        $this->expires = Jalali::toInput($center->license_expires_on);
        $this->province_id = (string) ($center->city?->province_id ?? '');
    }
}
