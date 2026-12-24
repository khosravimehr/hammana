<?php

namespace Tests;

use App\Models\User;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Members\Models\City;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Models\ProfileAttribute;
use App\Modules\Members\Models\ProfileAttributeValue;
use App\Modules\Members\Services\ProfileService;
use App\Modules\Notifications\Contracts\SmsGateway;
use App\Modules\Notifications\Sms\FakeSmsGateway;
use App\Modules\Questionnaires\Models\MemberAnswer;
use App\Modules\Questionnaires\Models\Question;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Assert;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase {
        migrateDatabases as private frameworkMigrations;
    }

    /** Opt in to a process-local database with forward migrations only. */
    protected function migrateDatabases(): void
    {
        if (getenv('ZARYAB_MEMORY_TESTS') !== '1') {
            $this->frameworkMigrations();

            return;
        }

        $connection = DB::connection();
        if ($connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('Isolated tests require SQLite :memory:.');
        }
        $this->artisan('migrate', ['--seed' => $this->seed])->assertExitCode(0);
    }

    /** Seeds roles, permissions and legal documents once per test run. */
    protected bool $seed = true;

    protected FakeSmsGateway $sms;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sms = new FakeSmsGateway(storage_path('framework/testing/sms-outbox-'.getmypid().'.json'));
        $this->sms->clear();
        $this->app->instance(SmsGateway::class, $this->sms);
    }

    protected function tearDown(): void
    {
        $this->sms->clear();

        parent::tearDown();
    }

    /** The OTP code from the latest SMS sent to a number. */
    protected function lastCodeFor(string $mobile): string
    {
        $message = $this->sms->latestFor($mobile);
        Assert::assertNotNull($message, "No SMS was sent to {$mobile}.");
        Assert::assertSame(1, preg_match('/(\d{6})/', $message['text'], $m), 'SMS has no code.');

        return $m[1];
    }

    protected function member(array $attributes = []): User
    {
        return User::factory()->member()->create($attributes);
    }

    protected function staff(string $role, array $attributes = []): User
    {
        return User::factory()->withRole($role)->create($attributes);
    }

    /** A member with every required profile field filled (and the national ID, when given). */
    protected function completeMember(array $attributes = [], string $gender = 'female', ?string $nationalId = null): User
    {
        $user = $this->member($attributes);
        $this->giveCompleteProfile($user, $gender);

        if ($nationalId !== null) {
            app(ProfileService::class)->setNationalId($user, $nationalId);
        }

        return $user->fresh();
    }

    /** Fills every required profile field (and the required "smoking" attribute) for a user. */
    protected function giveCompleteProfile(User $user, string $gender = 'female'): void
    {
        $city = City::where('name', 'تهران')->firstOrFail();

        $profile = MemberProfile::create([
            'user_id' => $user->id, 'gender' => $gender, 'birth_date' => now()->subYears(28)->startOfDay(),
            'marital_status' => 'single', 'height_cm' => 170, 'province_id' => $city->province_id, 'city_id' => $city->id,
            'education' => 'bachelor', 'occupation' => 'مهندس',
        ]);
        ProfileAttributeValue::create(['user_id' => $user->id, 'profile_attribute_id' => ProfileAttribute::where('key', 'smoking')->value('id'), 'value' => 'no']);

        app(ProfileService::class)->refreshCompletion($profile->fresh());
        $this->answerBasicQuestionnaire($user);
    }

    /**
     * Stores an answer the way the questionnaire does (encrypted payload; primary facet unless a
     * full payload is given) and invalidates the member's compiled vector.
     */
    protected function storeAnswer(User $user, string $key, mixed $value, ?array $payload = null): MemberAnswer
    {
        $question = Question::with('currentVersion')->where('key', $key)->firstOrFail();
        $answer = MemberAnswer::updateOrCreate(
            ['user_id' => $user->id, 'question_id' => $question->id],
            ['question_version_id' => $question->current_version_id, 'payload' => $payload ?? [$question->currentVersion->primary_facet => $value],
                'revision' => 1, 'needs_reconfirmation' => false, 'answered_at' => now()],
        );
        DB::table('member_compatibility_vectors')->where('user_id', $user->id)->delete();
        MemberProfile::touchMatching($user->id);

        return $answer;
    }

    /** The required questions of the basic questionnaire, answered permissively (no deal breakers). */
    protected function answerBasicQuestionnaire(User $user): void
    {
        $this->storeAnswer($user, 'pref_age_range', ['min' => 18, 'max' => 80]);
        $this->storeAnswer($user, 'pref_marital', ['single', 'divorced', 'widowed']);
        $all = fn (string $key) => Question::with('currentVersion.options')->where('key', $key)->first()->currentVersion->options->pluck('value')->all();
        $this->storeAnswer($user, 'children.want', null, ['self' => 'yes', 'expectation' => $all('children.want')]);
        $this->storeAnswer($user, 'career.spouse_work', null, ['self' => 'full_time', 'expectation' => $all('career.spouse_work')]);
        $this->storeAnswer($user, 'residence.migration', null, ['self' => 'unlikely', 'expectation' => $all('residence.migration')]);
    }

    /** Marks Service A and B verified directly (for tests about other features). */
    protected function verifyIdentity(User $user): void
    {
        foreach (['A', 'B'] as $service) {
            IdentityVerification::updateOrCreate(['user_id' => $user->id, 'service' => $service], [])
                ->forceFill(['status' => 'verified', 'verified_at' => now()])->save();
        }
    }
}
