<?php

namespace App\Modules\Counseling\Services;

use App\Models\User;
use App\Modules\Counseling\Enums\ApprovalStatus as S;
use App\Modules\Counseling\Enums\CenterRole;
use App\Modules\Counseling\Models\CenterUser;
use App\Modules\Counseling\Models\CounselingCenter;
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
 * Center applications. One code path for self-registered and admin-created centers: the same
 * fields, validation, document rules and approval workflow (docs/COUNSELING-DESIGN.md §3).
 */
class CenterApplications
{
    public function __construct(
        private readonly ApprovalWorkflow $workflow,
        private readonly CounselingDocuments $documents,
        private readonly CounselingNotifier $notify,
        private readonly CenterAccess $access,
        private readonly SmsService $sms,
        private readonly AuditLogger $audit,
    ) {}

    /** Validation rules for the center form (keys are the model's columns). */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'center_type' => ['required', Rule::in(array_keys(CounselingCatalog::CENTER_TYPES))],
            'specialties' => ['required', 'array', 'min:1'],
            'specialties.*' => [Rule::in(array_keys(CounselingCatalog::SPECIALTIES))],
            'license_no' => ['required', 'string', 'max:60'],
            'license_issuer' => ['required', 'string', 'max:120'],
            'license_expires_on' => ['nullable', 'date'],
            'phone' => ['required', 'string', 'regex:/^0\d{9,10}$/'],
            'email' => ['nullable', 'email', 'max:120'],
            'website' => ['nullable', 'url:https,http', 'max:200'],
            'city_id' => ['required', Rule::exists('cities', 'id')],
            'address' => ['required', 'string', 'min:10', 'max:300'],
            'postal_code' => ['nullable', 'regex:/^\d{10}$/'],
            'description' => ['required', 'string', 'min:30', 'max:2000'],
            'representative_name' => ['required', 'string', 'max:120'],
            'representative_position' => ['required', 'string', 'max:80'],
            'representative_mobile' => ['required', 'regex:/^09\d{9}$/'],
        ];
    }

    public static function attributes(): array
    {
        return [
            'name' => 'نام رسمی مرکز', 'center_type' => 'نوع مرکز', 'specialties' => 'حوزه‌های تخصصی',
            'license_no' => 'شماره پروانه', 'license_issuer' => 'مرجع صدور پروانه', 'license_expires_on' => 'تاریخ پایان اعتبار پروانه',
            'phone' => 'تلفن ثابت', 'email' => 'ایمیل', 'website' => 'وب‌سایت', 'city_id' => 'شهر', 'address' => 'نشانی',
            'postal_code' => 'کد پستی', 'description' => 'معرفی مرکز', 'representative_name' => 'نام نماینده',
            'representative_position' => 'سمت نماینده', 'representative_mobile' => 'موبایل نماینده',
        ];
    }

    /** A new applicant account opens its draft application (self-registration). */
    public function openForApplicant(User $owner, string $name): CounselingCenter
    {
        return DB::transaction(function () use ($owner, $name) {
            $center = new CounselingCenter(['name' => PersianText::normalize($name), 'representative_name' => $owner->fullName(), 'representative_mobile' => $owner->mobile]);
            $center->forceFill(['status' => S::Draft, 'source' => 'self', 'created_by' => $owner->id])->save();
            CenterUser::create(['counseling_center_id' => $center->id, 'user_id' => $owner->id, 'role' => CenterRole::Owner]);
            $owner->assignRole('center_manager');
            $this->workflow->record('center', $center->id, $center->id, null, S::Draft->value, $owner, 'ثبت‌نام مرکز');
            $this->audit->log('counseling.center_registered', $center, [], $owner);

            return $center;
        });
    }

    /** An admin creates a center directly (same data and lifecycle). */
    public function createByAdmin(array $data, User $admin): CounselingCenter
    {
        if (! $admin->can('counseling.manage')) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($data, $admin) {
            $center = new CounselingCenter($this->clean($data));
            $center->forceFill(['status' => S::Draft, 'source' => 'admin', 'created_by' => $admin->id])->save();
            $this->workflow->record('center', $center->id, $center->id, null, S::Draft->value, $admin, 'ثبت مرکز توسط مدیر هم‌مانا');
            $this->audit->log('counseling.center_created', $center, ['name' => $center->name], $admin);

            return $center;
        });
    }

    /**
     * Saves the form. Center users may edit while the application is editable; once approved
     * only the public profile (official fields stay as approved). Nothing while under review.
     * Admins with counseling.manage may edit anything at any time.
     *
     * @throws InvalidArgumentException('locked')
     */
    public function update(CounselingCenter $center, array $data, User $actor): void
    {
        $admin = $actor->can('counseling.manage');
        if (! $admin && ! $this->access->belongsTo($actor, $center->id, 'manage')) {
            throw new AuthorizationException;
        }
        $data = $this->clean($data);
        if (! $admin) {
            if ($center->status->isPending() || $center->status === S::Suspended) {
                throw new InvalidArgumentException('locked');
            }
            if ($center->status === S::Approved) {
                $data = array_diff_key($data, array_flip(CounselingCenter::OFFICIAL_FIELDS));
            }
        }
        $center->fill($data);
        $changed = array_keys($center->getDirty());
        $center->save();
        if ($changed !== []) {
            $this->audit->log('counseling.center_updated', $center, ['fields' => $changed], $actor);
        }
    }

    /**
     * Fields and documents still missing before the application can be submitted.
     *
     * @return list<string>
     */
    public static function missingFields(CounselingCenter $center): array
    {
        $validator = validator($center->only(array_keys(self::rules())) + ['specialties' => $center->specialties ?? []], self::rules(), [], self::attributes());
        $missing = array_values(array_unique(array_map(fn ($k) => self::attributes()[explode('.', $k)[0]] ?? $k, array_keys($validator->errors()->toArray()))));

        return $missing;
    }

    public function missing(CounselingCenter $center): array
    {
        $missing = self::missingFields($center);
        foreach ($this->documents->completeness($center, null)['missing'] as $doc) {
            $missing[] = 'مدرک: '.$doc;
        }

        return $missing;
    }

    /** @throws InvalidArgumentException('incomplete'|'state') */
    public function submit(CounselingCenter $center, User $actor): void
    {
        if (! $this->access->belongsTo($actor, $center->id, 'manage') && ! $actor->can('counseling.manage')) {
            throw new AuthorizationException;
        }
        if ($this->missing($center) !== []) {
            throw new InvalidArgumentException('incomplete');
        }
        $this->workflow->apply($center, 'submit', $actor);
        $this->notify->reviewers("درخواست عضویت مرکز مشاوره «{$center->name}» برای بررسی ارسال شد.", route('admin.counseling.center', $center->id));
    }

    /**
     * Admin decision: review | approve | request_info | reject | suspend | reactivate.
     *
     * @throws InvalidArgumentException('documents'|'state'|'message')
     */
    public function decide(CounselingCenter $center, string $action, User $admin, ?string $message = null, ?string $internal = null): void
    {
        $this->workflow->apply($center, $action, $admin, $message, $internal);
        $center->refresh();
        $this->access->forget();

        if ($action === 'suspend') {
            $this->notify->suspension($center->id);
        }

        $text = match ($action) {
            'approve' => "مرکز «{$center->name}» در هم‌مانا تأیید شد. اکنون می‌توانید پرونده مشاوران را برای بررسی ارسال کنید.",
            'request_info' => "برای درخواست مرکز «{$center->name}» اطلاعات یا مدارک تکمیلی لازم است.",
            'reject' => "درخواست عضویت مرکز «{$center->name}» پذیرفته نشد.",
            'suspend' => "فعالیت مرکز «{$center->name}» در هم‌مانا تعلیق شد و رزرو تازه بسته است.",
            'reactivate' => "فعالیت مرکز «{$center->name}» در هم‌مانا دوباره برقرار شد.",
            default => null,
        };
        if ($text !== null) {
            $this->notify->centerManagers($center->id, $text, route('center.dashboard'), 'center_application_update');
        }
    }

    // ── Center accounts (owner, managers, reception) ─────────────────────

    /**
     * Adds a sign-in account to a center (owner by an admin, or managers/staff by the owner).
     * No password is created or shown: the person sets one through "forgot password".
     *
     * @throws InvalidArgumentException('mobile'|'taken')
     */
    public function addUser(CounselingCenter $center, string $mobile, string $firstName, string $lastName, CenterRole $role, User $actor): CenterUser
    {
        $admin = $actor->can('counseling.manage');
        if (! $admin && ! $this->access->belongsTo($actor, $center->id, 'team')) {
            throw new AuthorizationException;
        }
        if ($role === CenterRole::Owner && ! $admin) {
            throw new AuthorizationException;
        }
        $mobile = Mobile::normalize($mobile) ?? throw new InvalidArgumentException('mobile');

        $member = DB::transaction(function () use ($center, $mobile, $firstName, $lastName, $role, $actor) {
            $user = User::where('mobile', $mobile)->lockForUpdate()->first();
            if ($user !== null && ($user->isMember() || $user->isStaff() || CenterUser::where('user_id', $user->id)->exists())) {
                throw new InvalidArgumentException('taken');   // one account, one role in the platform
            }
            if ($user === null) {
                $user = new User([
                    'mobile' => $mobile,
                    'first_name' => PersianText::normalize($firstName), 'last_name' => PersianText::normalize($lastName),
                    'password' => Str::random(40),
                ]);
                $user->forceFill(['mobile_verified_at' => now()])->save();
            }
            $user->assignRole('center_manager');

            return CenterUser::create(['counseling_center_id' => $center->id, 'user_id' => $user->id, 'role' => $role, 'added_by' => $actor->id]);
        });

        $this->sms->sendTemplate($mobile, 'center_account', ['link' => route('password.request')], $member->user_id);
        $this->audit->log('counseling.center_user_added', $center, ['user' => $member->user_id, 'role' => $role->value], $actor);
        $this->access->forget();

        return $member;
    }

    public function removeUser(CenterUser $member, User $actor): void
    {
        $admin = $actor->can('counseling.manage');
        if (! $admin && ! $this->access->belongsTo($actor, $member->counseling_center_id, 'team')) {
            throw new AuthorizationException;
        }
        if ($member->role === CenterRole::Owner && ! $admin) {
            throw new AuthorizationException;
        }
        if ($member->user_id === $actor->id) {
            throw new InvalidArgumentException('self');
        }
        DB::transaction(function () use ($member) {
            $user = $member->user;
            $member->delete();
            $user->removeRole('center_manager');
        });
        $this->audit->log('counseling.center_user_removed', $member->center, ['user' => $member->user_id], $actor);
        $this->access->forget();
    }

    private function clean(array $data): array
    {
        $data = array_intersect_key($data, self::rules());
        foreach (['name', 'license_issuer', 'address', 'description', 'representative_name', 'representative_position'] as $k) {
            if (isset($data[$k]) && is_string($data[$k])) {
                $data[$k] = PersianText::normalize(trim($data[$k]));
            }
        }
        foreach (['email', 'website', 'postal_code', 'license_expires_on'] as $k) {
            if (array_key_exists($k, $data) && blank($data[$k])) {
                $data[$k] = null;
            }
        }
        if (isset($data['specialties'])) {
            $data['specialties'] = array_values(array_intersect((array) $data['specialties'], array_keys(CounselingCatalog::SPECIALTIES)));
        }

        return $data;
    }
}
