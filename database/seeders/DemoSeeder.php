<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Enums\ConsultationMethod;
use App\Modules\Counseling\Enums\DocumentStatus;
use App\Modules\Counseling\Models\CounselingDocumentType;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Services\CenterApplications;
use App\Modules\Counseling\Services\CounselingDocuments;
use App\Modules\Counseling\Services\CounselorRegistry;
use App\Modules\Counseling\Services\ScheduleService;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Introductions\Exceptions\IntroductionRefused;
use App\Modules\Introductions\Services\IntroductionService;
use App\Modules\Members\Models\City;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Models\ProfileAttribute;
use App\Modules\Members\Models\ProfileAttributeValue;
use App\Modules\Members\Services\ProfileService;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Wallet\Enums\WalletTxType;
use App\Modules\Wallet\Services\WalletLedger;
use App\Support\KeyedHash;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\SampleAnswerer;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * LOCAL DEMO DATA ONLY. Refuses to run in production.
 * Every demo account uses the password "zaryab1404".
 *
 * maryam: complete profile, identity A+B verified (marked as a demo override)
 * ali:    complete profile, national ID on file, identity not started
 * zahra:  partly filled profile
 * reza:   no profile yet
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'zaryab1404';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder must not run in production.');
        }

        $staff = [
            ['09120000001', 'مدیر', 'ارشد', 'super_admin'],
            ['09120000002', 'مدیر', 'سامانه', 'administrator'],
            ['09120000003', 'کارشناس', 'پشتیبانی', 'support_operator'],
            ['09120000004', 'ناظر', 'محتوا', 'moderator'],
        ];

        foreach ($staff as [$mobile, $first, $last, $role]) {
            $this->account($mobile, $first, $last)->syncRoles([$role]);
        }

        $members = [
            ['09121111111', 'مریم', 'احمدی'],
            ['09122222222', 'علی', 'رضایی'],
            ['09123333333', 'زهرا', 'کریمی'],
            ['09124444444', 'رضا', 'موسوی'],
        ];

        foreach ($members as [$mobile, $first, $last]) {
            $this->account($mobile, $first, $last)->syncRoles(['member']);
        }

        $tehran = City::where('name', 'تهران')->first();
        $isfahan = City::where('name', 'اصفهان')->first();

        $this->profile('09121111111', [
            'gender' => 'female', 'birth_date' => CarbonImmutable::create(1996, 5, 12), 'marital_status' => 'single', 'height_cm' => 165,
            'province_id' => $tehran?->province_id, 'city_id' => $tehran?->id, 'education' => 'master', 'occupation' => 'معمار',
            'bio' => 'به طراحی، کتاب و طبیعت‌گردی علاقه دارم. خانواده برایم مهم است و دنبال همراهی صادق و آرام هستم.',
            'lifestyle' => 'صبح‌ها پیاده‌روی می‌کنم و آخر هفته‌ها را با خانواده می‌گذرانم.',
            'expectations' => 'احترام متقابل، گفت‌وگوی صادقانه و هدف‌های مشترک.',
        ], '0123456789', ['smoking' => 'no', 'religiosity' => 'medium', 'languages' => ['fa', 'en'], 'has_children' => false], verified: true);

        $this->profile('09122222222', [
            'gender' => 'male', 'birth_date' => CarbonImmutable::create(1992, 11, 3), 'marital_status' => 'single', 'height_cm' => 180,
            'province_id' => $isfahan?->province_id, 'city_id' => $isfahan?->id, 'education' => 'bachelor', 'occupation' => 'مهندس نرم‌افزار',
            'bio' => 'برنامه‌نویس هستم و در اوقات فراغت کوهنوردی و عکاسی می‌کنم.',
        ], '0234567899', ['smoking' => 'no', 'languages' => ['fa']]);

        $this->profile('09123333333', [
            'gender' => 'female', 'birth_date' => CarbonImmutable::create(1998, 2, 20), 'marital_status' => 'single', 'height_cm' => 160,
        ]);

        $this->answers('09121111111', ['pref_age_range' => ['min' => 28, 'max' => 38], 'pref_marital' => ['single'], 'pref_education' => ['bachelor', 'master', 'doctorate'],
            'pref_smoking' => ['no'], 'wants_children' => 'yes', 'life_priority' => 'family', 'work_after_marriage' => 'support', 'hobbies' => ['reading', 'nature', 'art'],
            'favorite_book' => 'بوف کور']);
        $this->answers('09122222222', ['pref_age_range' => ['min' => 24, 'max' => 33], 'pref_marital' => ['single'], 'pref_education' => ['bachelor', 'master'],
            'pref_smoking' => ['no', 'sometimes'], 'wants_children' => 'yes', 'life_priority' => 'balance', 'work_after_marriage' => 'support', 'hobbies' => ['nature', 'tech', 'travel']]);

        $this->community();
        $this->assessments();
        $this->introductions();
        $this->counseling();
    }

    /**
     * Counseling: an approved center (owner manager1) with an approved counselor (counselor1)
     * offering in-person and online sessions, plus a second center still in draft (center2).
     * Everything goes through the real services, so statuses, history and audit are consistent.
     */
    private function counseling(): void
    {
        if (CounselingCenter::exists()) {
            return;
        }
        $this->call(CounselingDocumentTypesSeeder::class);

        $admin = User::where('mobile', '09120000001')->firstOrFail();
        $applications = app(CenterApplications::class);
        $registry = app(CounselorRegistry::class);
        $schedule = app(ScheduleService::class);

        $owner = $this->account('09120000005', 'لیلا', 'نیک‌نام');
        $center = $applications->openForApplicant($owner, 'مرکز مشاوره آرامش');
        $applications->update($center, [
            'name' => 'مرکز مشاوره آرامش', 'center_type' => 'family', 'specialties' => ['pre_marriage', 'couples', 'family'],
            'license_no' => '12345', 'license_issuer' => 'سازمان نظام روان‌شناسی و مشاوره', 'license_expires_on' => now()->addYears(2)->toDateString(),
            'phone' => '02188000000', 'email' => 'info@aramesh.example', 'city_id' => City::where('name', 'تهران')->value('id'),
            'address' => 'تهران، خیابان ولیعصر، بالاتر از میدان ونک، پلاک ۱۰', 'postal_code' => '1969700000',
            'description' => 'مشاوره پیش از ازدواج و آمادگی برای زندگی مشترک با مشاوران دارای پروانه، حضوری و آنلاین.',
            'representative_name' => 'لیلا نیک‌نام', 'representative_position' => 'مدیر مرکز', 'representative_mobile' => '09120000005',
        ], $owner);
        $this->demoDocuments($center, null, $owner, $admin);
        $applications->submit($center->refresh(), $owner);
        $applications->decide($center->refresh(), 'approve', $admin, 'به هم‌مانا خوش آمدید.');

        $counselor = $registry->create($center->refresh(), [
            'first_name' => 'حامد', 'last_name' => 'رستگار', 'mobile' => '09120000006', 'title' => 'دکتر',
            'degree' => 'phd', 'field_of_study' => 'مشاوره خانواده', 'specialty' => 'مشاوره خانواده و ازدواج',
            'expertise' => ['pre_marriage', 'couples'], 'qualifications' => 'دکتری مشاوره خانواده، ده سال سابقه در مشاوره پیش از ازدواج.',
            'license_no' => '98765', 'license_issuer' => 'سازمان نظام روان‌شناسی و مشاوره', 'license_expires_on' => now()->addYear()->toDateString(),
            'experience_years' => 10, 'languages' => ['fa', 'az'],
            'bio' => 'همراه زوج‌ها برای شناخت بهتر یکدیگر پیش از ازدواج و ساختن رابطه‌ای پایدار.',
        ], $owner);
        $this->demoDocuments($center, $counselor, $owner, $admin);
        $registry->submit($counselor->refresh(), $owner);
        $registry->decide($counselor->refresh(), 'approve', $admin);
        $counselor->refresh()->user?->forceFill(['password' => self::PASSWORD, 'password_changed_at' => now()])->save();

        $schedule->saveMethod($counselor, ConsultationMethod::InPerson, ['is_enabled' => true, 'session_minutes' => 50, 'buffer_minutes' => 10, 'location_mode' => 'center', 'fee_toman' => 800000], $owner);
        $schedule->saveMethod($counselor, ConsultationMethod::Online, ['is_enabled' => true, 'session_minutes' => 45, 'buffer_minutes' => 15, 'online_provider' => 'link', 'meeting_link' => 'https://meet.example.test/zaryab-demo', 'fee_toman' => 600000], $owner);
        foreach ([0, 1, 2, 3] as $day) {   // Saturday–Tuesday mornings in person
            $schedule->addAvailability($counselor, ['weekday' => $day, 'starts_at' => '09:00', 'ends_at' => '13:00', 'methods' => ['in_person']], $owner);
        }
        foreach ([0, 2, 4] as $day) {      // Saturday, Monday, Wednesday evenings online
            $schedule->addAvailability($counselor, ['weekday' => $day, 'starts_at' => '17:00', 'ends_at' => '20:00', 'methods' => ['online']], $owner);
        }

        $applications->openForApplicant($this->account('09120000007', 'رضا', 'امینی'), 'مرکز مشاوره نوید');
    }

    /** One small PDF per required document type, uploaded and accepted. */
    private function demoDocuments(CounselingCenter $center, ?Counselor $counselor, User $owner, User $admin): void
    {
        $documents = app(CounselingDocuments::class);
        foreach (CounselingDocumentType::for($counselor ? 'counselor' : 'center')->where('is_required', true)->get() as $type) {
            $file = UploadedFile::fake()->createWithContent('demo-'.$type->id.'.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
            $document = $documents->upload($center, $counselor, $type, $file, $owner);
            $documents->review($document, DocumentStatus::Accepted, null, $admin);
        }
    }
    /** Trial credits for every demo member and one incoming request for maryam. */
    private function introductions(): void
    {
        foreach (User::role('member')->get() as $member) {
            app(MembershipService::class)->startTrial($member);
        }
        // Some wallet money for maryam (a demo deposit, as if paid at the gateway).
        $maryamId = User::where('mobile', '09121111111')->value('id');
        app(WalletLedger::class)->credit($maryamId, 20_000_000, WalletTxType::Deposit, 'demo:wallet:maryam', note: 'واریز نمایشی');

        $maryam = User::where('mobile', '09121111111')->first();
        $service = app(IntroductionService::class);
        foreach (User::whereBetween('mobile', ['09151000000', '09151000019'])->orderBy('mobile')->get() as $candidate) {
            if ($service->activeBetween($candidate->id, $maryam->id)) {
                return;
            }
            try {
                $service->send($candidate, $maryam);

                return;
            } catch (IntroductionRefused) {
                // not eligible for maryam (gender, age range, identity …): try the next one
            }
        }
    }

    /** Twenty more members with varied profiles and answers, so discovery has something to show. */
    private function community(): void
    {
        mt_srand(1404);
        $women = ['سارا', 'نرگس', 'فاطمه', 'الهام', 'مینا', 'نازنین', 'شیما', 'لیلا', 'پریسا', 'هانیه'];
        $men = ['محمد', 'حسین', 'امیر', 'مهدی', 'سعید', 'حامد', 'کاوه', 'بهزاد', 'پویا', 'آرش'];
        $lasts = ['صادقی', 'نوری', 'جعفری', 'رحیمی', 'حسینی', 'کریمی', 'محمدی', 'باقری', 'اکبری', 'یزدانی'];
        $jobs = ['معلم', 'پرستار', 'مهندس عمران', 'حسابدار', 'برنامه‌نویس', 'پزشک عمومی', 'طراح گرافیک', 'کارمند بانک', 'دانشجوی ارشد', 'وکیل'];
        $bios = [
            'آدم آرام و خانواده‌دوستی هستم و به گفت‌وگوی صادقانه اهمیت می‌دهم.',
            'عاشق سفر و طبیعتم و دنبال همراهی برای ساختن یک زندگی ساده و گرم هستم.',
            'کار و پیشرفت برایم مهم است، اما خانواده اولویت اول است.',
            'اهل کتاب و موسیقی‌ام و از آشپزی برای دیگران لذت می‌برم.',
        ];
        $capitals = City::where('is_capital', true)->whereIn('name', ['تهران', 'اصفهان', 'شیراز', 'مشهد', 'تبریز', 'کرج', 'رشت'])->get();
        $educations = ['diploma', 'associate', 'bachelor', 'bachelor', 'master', 'master', 'doctorate'];
        $hobbies = ['reading', 'sport', 'travel', 'nature', 'music', 'cinema', 'cooking', 'art', 'volunteer', 'tech'];
        $pick = fn (array $a) => $a[mt_rand(0, count($a) - 1)];

        for ($i = 0; $i < 20; $i++) {
            $female = $i % 2 === 0;
            $first = $female ? $women[intdiv($i, 2)] : $men[intdiv($i, 2)];
            $mobile = '0915'.str_pad((string) (1000000 + $i), 7, '0', STR_PAD_LEFT);
            $user = $this->account($mobile, $first, $pick($lasts));
            $user->syncRoles(['member']);

            $birthYear = mt_rand(1987, 2001);
            $city = $capitals[mt_rand(0, $capitals->count() - 1)];
            $age = (int) now()->format('Y') - $birthYear;

            $this->profile($mobile, [
                'gender' => $female ? 'female' : 'male',
                'birth_date' => CarbonImmutable::create($birthYear, mt_rand(1, 12), mt_rand(1, 28)),
                'marital_status' => mt_rand(1, 6) === 1 ? 'divorced' : 'single',
                'height_cm' => $female ? mt_rand(155, 175) : mt_rand(168, 190),
                'province_id' => $city->province_id, 'city_id' => $city->id,
                'education' => $pick($educations), 'occupation' => $pick($jobs), 'bio' => $pick($bios),
            ], null, [
                'smoking' => mt_rand(1, 5) === 1 ? 'sometimes' : 'no',
                'religiosity' => $pick(['high', 'medium', 'medium', 'low']),
            ], verified: $i % 3 !== 2);

            $shuffled = $hobbies;
            shuffle($shuffled);
            $this->answers($mobile, [
                'pref_age_range' => $female ? ['min' => $age - 1, 'max' => $age + 9] : ['min' => $age - 9, 'max' => $age + 1],
                'pref_marital' => mt_rand(1, 3) === 1 ? ['single', 'divorced'] : ['single'],
                'pref_education' => array_slice(['bachelor', 'master', 'doctorate', 'associate', 'diploma'], 0, mt_rand(2, 5)),
                'pref_smoking' => mt_rand(1, 3) === 1 ? ['no', 'sometimes'] : ['no'],
                'wants_children' => $pick(['yes', 'yes', 'maybe', 'no']),
                'life_priority' => $pick(['family', 'career', 'balance', 'education', 'faith']),
                'work_after_marriage' => $pick(['support', 'depends', 'support']),
                'hobbies' => array_slice($shuffled, 0, 3),
            ]);
        }
    }

    /** @param array<string, mixed> $answers question key => primary value (Phase 3 keys are mapped to their successors) */
    private function answers(string $mobile, array $answers): void
    {
        app(SampleAnswerer::class)->set(User::where('mobile', $mobile)->firstOrFail(), $answers);
    }

    /** Detailed assessment answers for the demo members (development only). */
    private function assessments(): void
    {
        $answerer = app(SampleAnswerer::class);
        foreach (User::whereIn('mobile', ['09121111111', '09122222222'])->orWhereBetween('mobile', ['09151000000', '09151000019'])->orderBy('id')->get() as $i => $user) {
            $overrides = match ($user->mobile) {
                // A demo deal breaker: demo06 does not want children and will not compromise,
                // so maryam (who does) and demo06 are not suggested to each other.
                'demo06' => ['children.want' => ['self' => 'no', 'expectation' => ['no', 'probably_not'], 'importance' => 4]],
                '09121111111' => ['children.want' => ['self' => 'yes', 'expectation' => ['yes', 'probably'], 'importance' => 3, 'flexibility' => 1]],
                default => [],
            };
            $answerer->fill($user, 1404 + $i, $user->mobile === '09122222222' ? 0.6 : 0.85, $overrides);
        }
    }

    private function account(string $mobile, string $first, string $last): User
    {
        $user = User::firstOrNew(['mobile' => $mobile]);
        $user->fill(['first_name' => $first, 'last_name' => $last]);

        if (! $user->exists) {
            $user->password = self::PASSWORD;
            $user->forceFill(['mobile_verified_at' => now(), 'password_changed_at' => now()]);
        }

        $user->save();

        return $user;
    }

    /** @param array<string, mixed> $data @param array<string, mixed> $extra */
    private function profile(string $mobile, array $data, ?string $nationalId = null, array $extra = [], bool $verified = false): void
    {
        $user = User::where('mobile', $mobile)->firstOrFail();
        $profile = MemberProfile::firstOrNew(['user_id' => $user->id]);
        $profile->fill($data);

        if ($nationalId !== null) {
            $profile->forceFill(['national_id' => $nationalId, 'national_id_hash' => KeyedHash::make('national_id', $nationalId)]);
        }
        $profile->save();

        foreach ($extra as $key => $value) {
            $attribute = ProfileAttribute::where('key', $key)->first();
            if ($attribute) {
                ProfileAttributeValue::updateOrCreate(['user_id' => $user->id, 'profile_attribute_id' => $attribute->id], ['value' => $value]);
            }
        }

        if ($verified) {
            foreach (['A', 'B'] as $service) {
                IdentityVerification::updateOrCreate(['user_id' => $user->id, 'service' => $service], [])
                    ->forceFill(['status' => 'verified', 'verified_at' => now(), 'checked_at' => now(), 'provider' => 'fake', 'result_code' => 'demo_seed'])
                    ->save();
            }
        }

        app(ProfileService::class)->refreshCompletion($profile);
    }
}
