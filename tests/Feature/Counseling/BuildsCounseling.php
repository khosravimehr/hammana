<?php

namespace Tests\Feature\Counseling;

use App\Models\User;
use App\Modules\Counseling\Enums\ApprovalStatus;
use App\Modules\Counseling\Enums\CenterRole;
use App\Modules\Counseling\Enums\ConsultationMethod;
use App\Modules\Counseling\Models\CenterUser;
use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Services\CenterAccess;
use App\Modules\Counseling\Services\CenterApplications;
use App\Modules\Members\Models\City;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

/** Fixtures for the counseling tests: approved centers, bookable counselors, a fixed clock. */
trait BuildsCounseling
{
    /** Saturday 5 Dec 2026, 08:00 Tehran time (weekday 0 in the Iranian week). */
    protected function freezeClock(string $at = '2026-12-05 08:00:00'): CarbonImmutable
    {
        $now = CarbonImmutable::parse($at, 'Asia/Tehran');
        $this->travelTo($now);

        return $now;
    }

    /** A center user account with the given role (the owner signs up; others are added). */
    protected function centerAccount(CounselingCenter $center, CenterRole $role = CenterRole::Owner, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole('center_manager');
        CenterUser::create(['counseling_center_id' => $center->id, 'user_id' => $user->id, 'role' => $role]);
        app(CenterAccess::class)->forget();

        return $user;
    }

    /** A center that went through self-registration and is approved (complete official data). */
    protected function approvedCenter(string $name = 'مرکز مشاوره آرامش', array $attributes = []): CounselingCenter
    {
        $owner = User::factory()->create();
        $center = app(CenterApplications::class)->openForApplicant($owner, $name);
        $center->forceFill([...$this->centerData(), 'name' => $name, ...$attributes, 'status' => ApprovalStatus::Approved, 'approved_at' => now()])->save();
        app(CenterAccess::class)->forget();

        return $center->refresh();
    }

    protected function ownerOf(CounselingCenter $center): User
    {
        return CenterUser::where(['counseling_center_id' => $center->id, 'role' => CenterRole::Owner->value])->firstOrFail()->user;
    }

    /** Complete official data for a center application. */
    protected function centerData(): array
    {
        return [
            'center_type' => 'family', 'specialties' => ['pre_marriage', 'couples'],
            'license_no' => '12345', 'license_issuer' => 'سازمان نظام روان‌شناسی و مشاوره', 'license_expires_on' => now()->addYear()->toDateString(),
            'phone' => '02188000000', 'city_id' => City::query()->value('id'),
            'address' => 'تهران، خیابان ولیعصر، پلاک ۱۰، طبقه دوم', 'description' => 'مشاوره پیش از ازدواج و زوج‌درمانی با مشاوران دارای پروانه معتبر.',
            'representative_name' => 'لیلا نیک‌نام', 'representative_position' => 'مدیر مرکز', 'representative_mobile' => '09121234567',
        ];
    }

    /** Complete professional data for a counselor application. */
    protected function counselorData(array $overrides = []): array
    {
        return [
            'first_name' => 'حامد', 'last_name' => 'مشاوری', 'title' => 'دکتر', 'degree' => 'phd', 'field_of_study' => 'مشاوره خانواده',
            'specialty' => 'مشاوره ازدواج', 'expertise' => ['pre_marriage'], 'qualifications' => 'دکتری مشاوره خانواده و ده سال سابقه.',
            'license_no' => '98765', 'license_issuer' => 'سازمان نظام روان‌شناسی', 'license_expires_on' => now()->addYear()->toDateString(),
            'experience_years' => 10, 'languages' => ['fa'], 'bio' => 'همراه زوج‌ها برای شناخت بهتر یکدیگر پیش از ازدواج و ساختن رابطه‌ای پایدار.',
            ...$overrides,
        ];
    }

    /**
     * An approved, active counselor with both methods enabled (50-minute sessions, 10-minute
     * break) and 09:00–13:00 hours every day for both methods.
     */
    protected function bookableCounselor(CounselingCenter $center, array $attributes = [], bool $account = true): Counselor
    {
        $counselor = new Counselor([...$this->counselorData(), ...$attributes]);
        $user = $account ? User::factory()->withRole('counselor')->create(['first_name' => $counselor->first_name, 'last_name' => $counselor->last_name]) : null;
        $counselor->forceFill(['counseling_center_id' => $center->id, 'user_id' => $user?->id, 'status' => ApprovalStatus::Approved, 'approved_at' => now(), 'is_active' => true])->save();

        foreach (ConsultationMethod::cases() as $method) {
            $counselor->methods()->create([
                'method' => $method, 'is_enabled' => true, 'session_minutes' => 50, 'buffer_minutes' => 10,
                'location_mode' => 'center', 'online_provider' => $method === ConsultationMethod::Online ? 'link' : null,
                'meeting_link' => $method === ConsultationMethod::Online ? 'https://meet.example.test/room-'.$counselor->id : null,
            ]);
        }
        for ($day = 0; $day < 7; $day++) {
            $counselor->availabilities()->create(['weekday' => $day, 'starts_at' => '09:00:00', 'ends_at' => '13:00:00', 'methods' => ['in_person', 'online']]);
        }

        return $counselor->refresh();
    }

    protected function pdf(string $name = 'license.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
    }
}
