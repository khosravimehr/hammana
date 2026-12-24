<?php

namespace App\Modules\Counseling\Services;

use App\Models\User;
use App\Modules\Counseling\Enums\ApprovalStatus as S;
use App\Modules\Counseling\Enums\ConsultationMethod;
use App\Modules\Counseling\Models\CenterUser;
use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Support\CounselingCatalog;
use App\Modules\Notifications\Services\SmsService;
use App\Support\Audit\AuditLogger;
use App\Support\Iran\Mobile;
use App\Support\Iran\PersianText;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Counselors of a center: registration by the center (or an admin), their own approval
 * lifecycle, and the center's on/off switch. A counselor always belongs to exactly one center
 * and every lookup is scoped by that center.
 */
class CounselorRegistry
{
    public function __construct(
        private readonly ApprovalWorkflow $workflow,
        private readonly CounselingDocuments $documents,
        private readonly CounselingNotifier $notify,
        private readonly CenterAccess $access,
        private readonly SmsService $sms,
        private readonly AuditLogger $audit,
    ) {}

    public static function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:80'],
            'mobile' => ['nullable', 'regex:/^09\d{9}$/'],
            'title' => ['nullable', 'string', 'max:30'],
            'degree' => ['required', Rule::in(array_keys(CounselingCatalog::DEGREES))],
            'field_of_study' => ['required', 'string', 'max:120'],
            'specialty' => ['required', 'string', 'max:150'],
            'expertise' => ['required', 'array', 'min:1'],
            'expertise.*' => [Rule::in(array_keys(CounselingCatalog::SPECIALTIES))],
            'qualifications' => ['required', 'string', 'min:10', 'max:2000'],
            'license_no' => ['required', 'string', 'max:60'],
            'license_issuer' => ['required', 'string', 'max:120'],
            'license_expires_on' => ['nullable', 'date'],
            'experience_years' => ['required', 'integer', 'min:0', 'max:60'],
            'languages' => ['required', 'array', 'min:1'],
            'languages.*' => [Rule::in(array_keys(CounselingCatalog::LANGUAGES))],
            'bio' => ['required', 'string', 'min:30', 'max:2000'],
        ];
    }

    public static function attributes(): array
    {
        return [
            'first_name' => 'نام', 'last_name' => 'نام خانوادگی', 'mobile' => 'موبایل', 'title' => 'عنوان',
            'degree' => 'مدرک تحصیلی', 'field_of_study' => 'رشته تحصیلی', 'specialty' => 'تخصص اصلی',
            'expertise' => 'حوزه‌های کاری', 'qualifications' => 'سوابق و مدارک تحصیلی', 'license_no' => 'شماره پروانه',
            'license_issuer' => 'مرجع صدور پروانه', 'license_expires_on' => 'تاریخ پایان اعتبار پروانه',
            'experience_years' => 'سال‌های تجربه', 'languages' => 'زبان‌ها', 'bio' => 'معرفی',
        ];
    }

    /**
     * @throws InvalidArgumentException('center') when the center is suspended (center users only)
     */
    public function create(CounselingCenter $center, array $data, User $actor): Counselor
    {
        $admin = $this->authorize($center, $actor);
        if (! $admin && $center->status === S::Suspended) {
            throw new InvalidArgumentException('center');
        }

        return DB::transaction(function () use ($center, $data, $actor) {
            $counselor = new Counselor($this->clean($data));
            $counselor->forceFill(['counseling_center_id' => $center->id, 'status' => S::Draft, 'is_active' => true])->save();
            foreach (ConsultationMethod::cases() as $method) {
                $counselor->methods()->create([
                    'method' => $method, 'is_enabled' => false,
                    'session_minutes' => (int) setting('counseling.default_session_minutes'),
                    'buffer_minutes' => (int) setting('counseling.default_buffer_minutes'),
                ]);
            }
            $this->workflow->record('counselor', $counselor->id, $center->id, null, S::Draft->value, $actor, 'ثبت مشاور');
            $this->audit->log('counseling.counselor_created', $counselor, ['center_id' => $center->id], $actor);

            return $counselor;
        });
    }

    /** Same locking rules as the center application. */
    public function update(Counselor $counselor, array $data, User $actor): void
    {
        $admin = $this->authorize($counselor->center, $actor);
        $data = $this->clean($data);
        if (! $admin) {
            if ($counselor->status->isPending() || $counselor->status === S::Suspended) {
                throw new InvalidArgumentException('locked');
            }
            if ($counselor->status === S::Approved) {
                $data = array_diff_key($data, array_flip(Counselor::OFFICIAL_FIELDS));
            }
        }
        $counselor->fill($data);
        $changed = array_keys($counselor->getDirty());
        $counselor->save();
        if ($changed !== []) {
            $this->audit->log('counseling.counselor_updated', $counselor, ['fields' => $changed], $actor);
        }
    }

    /** @return list<string> */
    public static function missingFields(Counselor $counselor): array
    {
        $values = $counselor->only(array_keys(self::rules()));
        $values['expertise'] = $counselor->expertise ?? [];
        $values['languages'] = $counselor->languages ?? [];
        $values['license_expires_on'] = $counselor->license_expires_on?->toDateString();
        $errors = validator($values, self::rules(), [], self::attributes())->errors()->toArray();
        $missing = array_values(array_unique(array_map(fn ($k) => self::attributes()[explode('.', $k)[0]] ?? $k, array_keys($errors))));

        return $missing;
    }

    public function missing(Counselor $counselor): array
    {
        $missing = self::missingFields($counselor);
        foreach ($this->documents->completeness($counselor->center, $counselor)['missing'] as $doc) {
            $missing[] = 'مدرک: '.$doc;
        }

        return $missing;
    }

    public function submit(Counselor $counselor, User $actor): void
    {
        $this->authorize($counselor->center, $actor);
        if ($counselor->center->status !== S::Approved) {
            throw new InvalidArgumentException('center');
        }
        if ($this->missing($counselor) !== []) {
            throw new InvalidArgumentException('incomplete');
        }
        $this->workflow->apply($counselor, 'submit', $actor);
        $this->notify->reviewers("مشاور «{$counselor->fullName()}» از مرکز «{$counselor->center->name}» برای بررسی ارسال شد.", route('admin.counseling.counselor', $counselor->id));
    }

    /** Admin decision; approving also opens a sign-in account when the counselor has a mobile. */
    public function decide(Counselor $counselor, string $action, User $admin, ?string $message = null, ?string $internal = null): void
    {
        $this->workflow->apply($counselor, $action, $admin, $message, $internal);
        $counselor->refresh();
        if ($action === 'approve') {
            $this->provisionAccount($counselor);
        }

        $name = $counselor->fullName();
        if ($action === 'suspend') {
            $this->notify->suspension($counselor->counseling_center_id, $counselor->id);
        }

        $text = match ($action) {
            'approve' => "مشاور «{$name}» تأیید شد. با تنظیم روش‌های مشاوره و ساعات کاری، برای رزرو اعضا نمایش داده می‌شود.",
            'request_info' => "برای مشاور «{$name}» اطلاعات یا مدارک تکمیلی لازم است.",
            'reject' => "درخواست ثبت مشاور «{$name}» پذیرفته نشد.",
            'suspend' => "فعالیت مشاور «{$name}» تعلیق شد و رزرو تازه برای او بسته است.",
            'reactivate' => "فعالیت مشاور «{$name}» دوباره برقرار شد.",
            default => null,
        };
        if ($text !== null) {
            $this->notify->centerManagers($counselor->counseling_center_id, $text, route('center.counselors.edit', $counselor->id), 'center_counselor_update');
        }
    }

    /** The center switches a counselor on or off (approval is not affected). */
    public function setActive(Counselor $counselor, bool $active, User $actor): void
    {
        $this->authorize($counselor->center, $actor);
        $counselor->forceFill(['is_active' => $active])->save();
        $this->audit->log('counseling.counselor_'.($active ? 'activated' : 'deactivated'), $counselor, [], $actor);
    }

    /** Lists a center's counselors; center users only ever get their own center's. */
    public function forCenter(CounselingCenter $center)
    {
        return Counselor::where('counseling_center_id', $center->id);
    }

    /** A counselor of the given center, or 404 (no cross-center access). */
    public function find(CounselingCenter $center, int $id): Counselor
    {
        return Counselor::where('counseling_center_id', $center->id)->findOrFail($id);
    }

    private function provisionAccount(Counselor $counselor): void
    {
        $mobile = Mobile::normalize((string) $counselor->mobile);
        if ($counselor->user_id !== null || $mobile === null) {
            return;
        }
        $user = User::where('mobile', $mobile)->first();
        if ($user !== null && ($user->isMember() || $user->isStaff() || Counselor::where('user_id', $user->id)->exists() || CenterUser::where('user_id', $user->id)->exists())) {
            return;   // that number already belongs to another kind of account: no login for now
        }
        if ($user === null) {
            $user = new User([
                'mobile' => $mobile,
                'first_name' => $counselor->first_name, 'last_name' => $counselor->last_name, 'password' => Str::random(40),
            ]);
            $user->forceFill(['mobile_verified_at' => now()])->save();
        }
        $user->assignRole('counselor');
        $counselor->forceFill(['user_id' => $user->id])->save();
        $this->sms->sendTemplate($mobile, 'counselor_account', ['link' => route('password.request')], $user->id);
    }

    /** @return bool whether the actor acts as an admin */
    private function authorize(CounselingCenter $center, User $actor): bool
    {
        if ($actor->can('counseling.manage')) {
            return true;
        }
        if (! $this->access->belongsTo($actor, $center->id, 'manage')) {
            throw new AuthorizationException;
        }

        return false;
    }

    private function clean(array $data): array
    {
        $data = array_intersect_key($data, self::rules());
        foreach (['first_name', 'last_name', 'title', 'field_of_study', 'specialty', 'qualifications', 'license_issuer', 'bio'] as $k) {
            if (isset($data[$k]) && is_string($data[$k])) {
                $data[$k] = PersianText::normalize(trim($data[$k]));
            }
        }
        foreach (['mobile', 'title', 'license_expires_on'] as $k) {
            if (array_key_exists($k, $data) && blank($data[$k])) {
                $data[$k] = null;
            }
        }
        foreach (['expertise' => CounselingCatalog::SPECIALTIES, 'languages' => CounselingCatalog::LANGUAGES] as $k => $catalog) {
            if (isset($data[$k])) {
                $data[$k] = array_values(array_intersect((array) $data[$k], array_keys($catalog)));
            }
        }

        return $data;
    }
}
