<?php

namespace App\Modules\Counseling\Livewire\Center;

use App\Modules\Counseling\Enums\ApprovalStatus;
use App\Modules\Counseling\Livewire\Concerns\HandlesDocuments;
use App\Modules\Counseling\Livewire\Concerns\WorksInCenter;
use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Services\CounselingDocuments;
use App\Modules\Counseling\Services\CounselorRegistry;
use App\Modules\Counseling\Support\CounselingCatalog;
use App\Support\Iran\Digits;
use App\Support\Iran\Jalali;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Registering and editing one counselor in steps (identity and license → expertise and
 * introduction → documents → review and submit). Center managers on /center/counselors/…,
 * admins on /admin/counseling/… — same rules (CounselorRegistry).
 */
class CounselorEditor extends Component
{
    use HandlesDocuments, WorksInCenter;

    private const STEPS = [
        1 => ['first_name', 'last_name', 'mobile', 'title', 'degree', 'field_of_study', 'license_no', 'license_issuer', 'license_expires_on', 'experience_years'],
        2 => ['specialty', 'expertise', 'languages', 'qualifications', 'bio'],
    ];

    #[Locked]
    public ?int $counselorId = null;

    #[Url]
    public int $step = 1;

    public array $form = [];

    public string $expires = '';

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public ?string $notice = null;

    public function mount(?int $counselor = null, ?CounselingCenter $center = null): void
    {
        if (request()->routeIs('admin.*')) {
            $centerId = $center?->id ?? Counselor::findOrFail($counselor)->counseling_center_id;
            $this->enterAdminMode($centerId);
        }
        $this->counselorId = $counselor;
        $this->step = $counselor ? max(1, min(4, $this->step)) : 1;
        $this->fillFrom($counselor ? $this->counselor() : new Counselor);
    }

    private function counselor(): Counselor
    {
        return app(CounselorRegistry::class)->find($this->center(), (int) $this->counselorId);
    }

    protected function documentOwner(): array
    {
        return [$this->center(), $this->counselor()];
    }

    public function goTo(int $step): void
    {
        if ($this->counselorId === null && $step > 1) {
            return;   // save the first step first
        }
        $this->step = max(1, min(4, $step));
        $this->resetValidation();
    }

    public function save(bool $next = true): void
    {
        $registry = app(CounselorRegistry::class);
        $fields = self::STEPS[$this->step] ?? [];
        $this->form = array_map(fn ($v) => is_string($v) ? trim(Digits::toLatin($v)) : $v, $this->form);
        $this->form['license_expires_on'] = $this->expires === '' ? null : Jalali::parseDate($this->expires)?->toDateString();
        if ($this->expires !== '' && $this->form['license_expires_on'] === null) {
            $this->addError('expires', 'تاریخ را به شکل ۱۴۰۵/۰۶/۳۱ وارد کنید.');

            return;
        }

        $keys = array_merge($fields, $this->step === 2 ? ['expertise.*', 'languages.*'] : []);
        $rules = array_intersect_key(CounselorRegistry::rules(), array_flip($keys));
        if (! $next) {
            $rules = array_map(fn ($r) => array_map(fn ($x) => $x === 'required' ? 'nullable' : $x, $r), $rules);
        }
        // A new counselor needs a name before anything can be saved.
        if ($this->counselorId === null) {
            $rules['first_name'] = CounselorRegistry::rules()['first_name'];
            $rules['last_name'] = CounselorRegistry::rules()['last_name'];
        }
        $rules = collect($rules)->mapWithKeys(fn ($r, $k) => ['form.'.$k => $r])->all();
        $attributes = collect(CounselorRegistry::attributes())->mapWithKeys(fn ($v, $k) => ['form.'.$k => $v])->all();
        $data = $this->validate($rules, [], $attributes)['form'] ?? [];
        $data = array_intersect_key($data + $this->form, array_flip($fields));

        try {
            if ($this->counselorId === null) {
                $counselor = $registry->create($this->center(), $data, Auth::user());
                session()->flash('status', 'مشاور ثبت شد. مراحل بعدی را کامل کنید.');
                $this->redirect($this->adminMode ? route('admin.counseling.counselor.edit', ['counselor' => $counselor->id, 'step' => 2]) : route('center.counselors.edit', ['counselor' => $counselor->id, 'step' => 2]));

                return;
            }
            $registry->update($this->counselor(), $data, Auth::user());
        } catch (InvalidArgumentException $e) {
            $this->notice = $e->getMessage() === 'center' ? 'ثبت مشاور تازه در زمان تعلیق مرکز امکان‌پذیر نیست.' : 'این مشاور در حال بررسی است؛ تا اعلام نتیجه امکان ویرایش نیست.';

            return;
        }
        $this->fillFrom($this->counselor());
        $this->notice = 'ذخیره شد.';
        if ($next) {
            $this->goTo($this->step + 1);
        }
    }

    public function updatedPhoto(CounselingDocuments $documents): void
    {
        $this->resetErrorBag('photo');
        if (! $this->photo instanceof TemporaryUploadedFile || $this->counselorId === null) {
            return;
        }
        try {
            $documents->setPhoto($this->counselor(), $this->photo, Auth::user());
            $this->notice = 'عکس ذخیره شد.';
        } catch (InvalidArgumentException) {
            $this->addError('photo', 'فقط تصویر JPG، PNG یا WebP تا ۴ مگابایت پذیرفته می‌شود.');
        } finally {
            $this->photo->delete();
            $this->photo = null;
        }
    }

    public function submit(CounselorRegistry $registry): void
    {
        try {
            $registry->submit($this->counselor(), Auth::user());
            session()->flash('status', 'مشاور برای بررسی ارسال شد.');
            $this->redirect($this->adminMode ? route('admin.counseling.counselor', $this->counselorId) : route('center.counselors'));
        } catch (InvalidArgumentException $e) {
            $this->addError('submit', match ($e->getMessage()) {
                'incomplete' => 'پیش از ارسال، موارد ناقص را کامل کنید.',
                'center' => 'ارسال مشاور برای بررسی پس از تأیید مرکز امکان‌پذیر است.',
                default => 'این مشاور در وضعیت فعلی قابل ارسال نیست.',
            });
        }
    }

    public function render(CounselorRegistry $registry)
    {
        $counselor = $this->counselorId ? $this->counselor()->load('events') : null;
        $status = $counselor?->status ?? ApprovalStatus::Draft;
        $locked = ! $this->adminMode && ($status->isPending() || $status === ApprovalStatus::Suspended);

        return view('counseling.center.counselor-editor', [
            'counselor' => $counselor,
            'status' => $status,
            'locked' => $locked,
            'officialLocked' => ! $this->adminMode && $status === ApprovalStatus::Approved,
            'steps' => ['هویت و پروانه', 'تخصص و معرفی', 'مدارک', 'بررسی و ارسال'],
            'degrees' => CounselingCatalog::DEGREES,
            'specialties' => CounselingCatalog::SPECIALTIES,
            'languages' => CounselingCatalog::LANGUAGES,
            'documentRows' => $counselor && $this->step === 3 ? $this->documentRows() : [],
            'missing' => $counselor && $this->step === 4 ? $registry->missing($counselor) : [],
            'backUrl' => $this->adminMode ? route('admin.counseling.center', $this->adminCenterId) : route('center.counselors'),
        ])->layout($this->panelLayout(), ['title' => $counselor ? 'مشاور: '.$counselor->fullName() : 'ثبت مشاور تازه']);
    }

    private function fillFrom(Counselor $c): void
    {
        $this->form = [
            'first_name' => $c->first_name ?? '', 'last_name' => $c->last_name ?? '', 'mobile' => $c->mobile ?? '', 'title' => $c->title ?? '',
            'degree' => $c->degree ?? '', 'field_of_study' => $c->field_of_study ?? '', 'license_no' => $c->license_no ?? '',
            'license_issuer' => $c->license_issuer ?? '', 'license_expires_on' => $c->license_expires_on?->toDateString(),
            'experience_years' => (string) ($c->experience_years ?? ''), 'specialty' => $c->specialty ?? '',
            'expertise' => $c->expertise ?? [], 'languages' => $c->languages ?? ['fa'], 'qualifications' => $c->qualifications ?? '', 'bio' => $c->bio ?? '',
        ];
        $this->expires = Jalali::toInput($c->license_expires_on);
    }
}
