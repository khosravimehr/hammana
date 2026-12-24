<?php

namespace App\Modules\Members\Livewire;

use App\Modules\Accounts\Rules\PersianName;
use App\Modules\Identity\Exceptions\IdentityActionRefused;
use App\Modules\Identity\Services\IdentityVerificationService;
use App\Modules\Members\Enums\Education;
use App\Modules\Members\Enums\Gender;
use App\Modules\Members\Enums\MaritalStatus;
use App\Modules\Members\Enums\PhotoVisibility;
use App\Modules\Members\Models\City;
use App\Modules\Members\Models\Province;
use App\Modules\Members\Rules\NoContactDetails;
use App\Modules\Members\Services\PhotoService;
use App\Modules\Members\Services\ProfileAttributeService;
use App\Modules\Members\Services\ProfileService;
use App\Support\Iran\Digits;
use App\Support\Iran\Jalali;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Morilog\Jalali\Jalalian;

/**
 * Four-step profile wizard. Each step saves on its own, so members can stop at any
 * point; the profile counts as complete once the required fields are filled.
 */
#[Layout('components.layouts.app')]
#[Title('پروفایل من')]
class ProfileEditor extends Component
{
    use WithFileUploads;

    public const MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];

    #[Url(as: 'step', history: true)]
    public int $step = 1;

    // Step 1
    public string $first_name = '';

    public string $last_name = '';

    public string $gender = '';

    public string $birth_year = '';

    public string $birth_month = '';

    public string $birth_day = '';

    public string $marital_status = '';

    public string $height_cm = '';

    // Step 2
    public string $province_id = '';

    public string $city_id = '';

    public string $education = '';

    public string $occupation = '';

    // Step 3
    public string $lifestyle = '';

    public string $expectations = '';

    public string $bio = '';

    /** @var array<string, mixed> configurable attribute values */
    public array $extra = [];

    // Step 4
    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public string $photo_visibility = 'verified_members';

    #[Locked]
    public ?string $notice = null;

    public function mount(ProfileService $profiles, ProfileAttributeService $attributes): void
    {
        $user = Auth::user();
        $profile = $profiles->profile($user);

        $this->step = max(1, min(4, $this->step));
        $this->first_name = $user->first_name;
        $this->last_name = $user->last_name;
        $this->gender = $profile->gender?->value ?? '';
        if ($profile->birth_date) {
            $j = Jalalian::fromDateTime($profile->birth_date);
            [$this->birth_year, $this->birth_month, $this->birth_day] = [(string) $j->getYear(), (string) $j->getMonth(), (string) $j->getDay()];
        }
        $this->marital_status = $profile->marital_status?->value ?? '';
        $this->height_cm = $profile->height_cm ? (string) $profile->height_cm : '';
        $this->province_id = (string) ($profile->province_id ?? '');
        $this->city_id = (string) ($profile->city_id ?? '');
        $this->education = $profile->education?->value ?? '';
        $this->occupation = (string) $profile->occupation;
        $this->lifestyle = (string) $profile->lifestyle;
        $this->expectations = (string) $profile->expectations;
        $this->bio = (string) $profile->bio;
        $this->photo_visibility = $profile->photo_visibility->value;

        $values = $attributes->valuesFor($user);
        foreach ($attributes->active() as $attribute) {
            $value = $values[$attribute->key] ?? null;
            $this->extra[$attribute->key] = match ($attribute->type->value) {
                'multiselect' => (array) ($value ?? []),
                'boolean' => $value === null ? '' : ($value ? '1' : '0'),
                default => $value === null ? '' : (string) $value,
            };
        }
    }

    public function goTo(int $step): void
    {
        $this->resetValidation();
        $this->notice = null;
        $this->step = max(1, min(4, $step));
    }

    public function updatedProvinceId(): void
    {
        $this->city_id = '';
    }

    public function saveBasics(ProfileService $profiles, IdentityVerificationService $identity): void
    {
        $this->height_cm = Digits::toLatin($this->height_cm);
        $minAge = (int) setting('profile.min_age');

        $this->validate([
            'first_name' => ['required', 'string', 'max:60', new PersianName],
            'last_name' => ['required', 'string', 'max:80', new PersianName],
            'gender' => ['required', Rule::enum(Gender::class)],
            'birth_year' => ['required', 'integer'],
            'birth_month' => ['required', 'integer', 'between:1,12'],
            'birth_day' => ['required', 'integer', 'between:1,31'],
            'marital_status' => ['required', Rule::enum(MaritalStatus::class)],
            'height_cm' => ['required', 'integer', 'between:120,230'],
        ], [
            'height_cm.between' => 'قد باید بین ۱۲۰ تا ۲۳۰ سانتی‌متر باشد.',
        ], [
            'first_name' => 'نام', 'last_name' => 'نام خانوادگی', 'gender' => 'جنسیت', 'birth_year' => 'سال تولد',
            'birth_month' => 'ماه تولد', 'birth_day' => 'روز تولد', 'marital_status' => 'وضعیت تأهل', 'height_cm' => 'قد',
        ]);

        $birth = Jalali::parseDate("{$this->birth_year}/{$this->birth_month}/{$this->birth_day}");
        if ($birth === null) {
            $this->addError('birth_day', 'این تاریخ در تقویم وجود ندارد.');

            return;
        }
        $age = (int) floor($birth->diffInYears(now(), true));
        if ($birth->isFuture() || $age < $minAge || $age > 90) {
            $this->addError('birth_year', 'برای عضویت در هم‌مانا باید دست‌کم '.fa_num($minAge).' سال داشته باشید.');

            return;
        }

        try {
            $profiles->saveBasics(Auth::user(), [
                'first_name' => $this->first_name,
                'last_name' => $this->last_name,
                'gender' => $this->gender,
                'birth_date' => $birth,
                'marital_status' => $this->marital_status,
                'height_cm' => (int) $this->height_cm,
            ]);
        } catch (IdentityActionRefused $e) {
            $this->notice = null;
            $this->addError('first_name', $e->userMessage());

            return;
        }

        $this->advance(2);
    }

    public function saveLocation(ProfileService $profiles): void
    {
        $this->validate([
            'province_id' => ['required', 'integer', Rule::exists('provinces', 'id')],
            'city_id' => ['required', 'integer', Rule::exists('cities', 'id')->where('province_id', (int) $this->province_id)],
            'education' => ['required', Rule::enum(Education::class)],
            'occupation' => ['required', 'string', 'min:2', 'max:100', new NoContactDetails],
        ], [
            'city_id.exists' => 'شهر انتخاب‌شده در این استان نیست.',
        ], ['province_id' => 'استان', 'city_id' => 'شهر', 'education' => 'تحصیلات', 'occupation' => 'شغل']);

        $profiles->saveLocation(Auth::user(), [
            'province_id' => (int) $this->province_id,
            'city_id' => (int) $this->city_id,
            'education' => $this->education,
            'occupation' => $this->occupation,
        ]);

        $this->advance(3);
    }

    public function saveAbout(ProfileService $profiles, ProfileAttributeService $attributes): void
    {
        $active = $attributes->active();

        $this->validate([
            'lifestyle' => ['nullable', 'string', 'max:1000', new NoContactDetails],
            'expectations' => ['nullable', 'string', 'max:1000', new NoContactDetails],
            'bio' => ['nullable', 'string', 'max:1500', new NoContactDetails],
            ...$attributes->rules($active),
        ], [], [
            'lifestyle' => 'سبک زندگی', 'expectations' => 'انتظارات از ازدواج', 'bio' => 'معرفی', ...$attributes->labels($active),
        ]);

        $profiles->saveAbout(Auth::user(), [
            'lifestyle' => $this->lifestyle,
            'expectations' => $this->expectations,
            'bio' => $this->bio,
        ], $this->extra);

        $this->advance(4);
    }

    /** Check a newly chosen file right away, so an earlier error never outlives the file it was about. */
    public function updatedPhoto(): void
    {
        $this->resetErrorBag('photo');
        $this->validatePhoto();
    }

    public function uploadPhoto(PhotoService $photos): void
    {
        $min = (int) config('zaryab.photos.min_edge');
        $this->validatePhoto();

        try {
            $photos->upload(Auth::user(), $this->photo);
        } catch (InvalidArgumentException $e) {
            $this->addError('photo', match ($e->getMessage()) {
                'too_small' => 'عکس باید دست‌کم '.fa_num($min).'×'.fa_num($min).' پیکسل باشد.',
                'too_large' => 'ابعاد عکس بیش از حد بزرگ است.',
                default => 'این فایل قابل پردازش نیست. عکس دیگری انتخاب کنید.',
            });
            $this->photo?->delete();
            $this->photo = null;

            return;
        }

        $this->photo->delete();
        $this->photo = null;
        $this->notice = 'عکس بارگذاری شد و پس از بررسی کارشناسان نمایش داده می‌شود.';
    }

    private function validatePhoto(): void
    {
        $kb = (int) setting('photos.max_upload_kb');
        $min = (int) config('zaryab.photos.min_edge');

        $this->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:'.implode(',', PhotoService::MIMES), "max:{$kb}", "dimensions:min_width={$min},min_height={$min}"],
        ], [
            'photo.required' => 'یک عکس انتخاب کنید.',
            'photo.image' => 'فایل انتخاب‌شده تصویر نیست.',
            'photo.mimes' => 'فقط عکس‌های JPG، PNG یا WebP پذیرفته می‌شود.',
            'photo.mimetypes' => 'فقط عکس‌های JPG، PNG یا WebP پذیرفته می‌شود.',
            'photo.max' => 'حجم عکس نباید از '.fa_num((int) round($kb / 1024)).' مگابایت بیشتر باشد.',
            'photo.dimensions' => 'عکس باید دست‌کم '.fa_num($min).'×'.fa_num($min).' پیکسل باشد.',
        ]);
    }

    public function removePhoto(PhotoService $photos): void
    {
        $photos->removeAll(Auth::user());
        $this->notice = 'عکس پروفایل حذف شد.';
    }

    public function savePrivacy(ProfileService $profiles): void
    {
        $this->validate(['photo_visibility' => ['required', Rule::enum(PhotoVisibility::class)]]);
        $profiles->savePhotoVisibility(Auth::user(), PhotoVisibility::from($this->photo_visibility));
        $this->notice = 'تنظیم نمایش عکس ذخیره شد.';
    }

    public function render(ProfileService $profiles, PhotoService $photos, ProfileAttributeService $attributes, IdentityVerificationService $identity)
    {
        $user = Auth::user();
        $profile = $profiles->profile($user)->load('user', 'city');
        $currentYear = Jalalian::now()->getYear();
        $minAge = (int) setting('profile.min_age');
        $active = $attributes->active();
        $saved = $attributes->valuesFor($user);

        return view('members.profile-editor', [
            'profile' => $profile,
            'previewAttributes' => $active
                ->filter(fn ($a) => $a->visible_to_members && array_key_exists($a->key, $saved))
                ->map(fn ($a) => [$a->label, $a->display($saved[$a->key])])->values()->all(),
            'missing' => $profiles->missing($profile),
            'identityLocked' => $identity->identityLocked($user),
            'steps' => ['اطلاعات پایه', 'محل زندگی و کار', 'درباره من', 'عکس و حریم خصوصی'],
            'years' => range($currentYear - $minAge, $currentYear - 90),
            'months' => self::MONTHS,
            'genders' => Gender::options(),
            'maritalStatuses' => MaritalStatus::options(),
            'educations' => Education::options(),
            'provinces' => Province::orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'cities' => $this->province_id !== '' ? City::where('province_id', (int) $this->province_id)->orderByDesc('is_capital')->orderBy('name')->get(['id', 'name']) : collect(),
            'attributeFields' => $active,
            'currentPhoto' => $photos->current($user),
            'pendingPhoto' => $photos->pending($user),
            'rejectedPhoto' => $photos->lastRejected($user),
            'visibilities' => PhotoVisibility::cases(),
            'maxUploadMb' => (int) round(setting('photos.max_upload_kb') / 1024),
        ]);
    }

    private function advance(int $next): void
    {
        $this->notice = 'ذخیره شد.';
        $this->step = $next;
    }
}
