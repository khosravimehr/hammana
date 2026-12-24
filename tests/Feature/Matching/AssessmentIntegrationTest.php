<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Accounts\Services\AccountAnonymiser;
use App\Modules\Introductions\Models\IntroductionRequest;
use App\Modules\Introductions\Services\IntroductionService;
use App\Modules\Matching\Assessment\AssessmentService;
use App\Modules\Matching\Models\CompatibilityCalculation;
use App\Modules\Matching\Services\DiscoveryService;
use App\Modules\Membership\Enums\LotKind;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Questionnaires\Models\MemberSensitiveConsent;
use App\Modules\Questionnaires\Models\Question;
use App\Modules\Questionnaires\Models\QuestionnaireDomain;
use App\Modules\Questionnaires\Services\AnswerPresenter;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/** The assessment inside the rest of hammana: discovery, profiles, introductions, privacy, deletion. */
class AssessmentIntegrationTest extends TestCase
{
    private function ready(string $gender): User
    {
        $user = $this->completeMember([], $gender);
        $this->verifyIdentity($user);
        app(MembershipService::class)->extend($user->id, 60, 'admin', 'test', $user->id);
        app(CreditLedger::class)->grant($user->id, LotKind::Trial, 3, now()->addDays(30), 'trial:'.$user->id);

        return $user;
    }

    private function ids(User $viewer): array
    {
        return collect(app(DiscoveryService::class)->search($viewer, [], 'best', 1, 100)->items())->map(fn ($c) => $c['profile']->user_id)->all();
    }

    public function test_a_deal_breaker_hides_the_pair_from_each_other_everywhere(): void
    {
        $woman = $this->ready('female');
        $noKids = $this->ready('male');
        $other = $this->ready('male');
        $this->storeAnswer($woman, 'children.want', null, ['self' => 'yes', 'expectation' => ['yes', 'probably'], 'importance' => 4]);
        $this->storeAnswer($noKids, 'children.want', null, ['self' => 'no', 'expectation' => ['no', 'probably_not']]);

        $this->assertContains($other->id, $this->ids($woman));
        $this->assertNotContains($noKids->id, $this->ids($woman));
        $this->assertNotContains($woman->id, $this->ids($noKids), 'Hidden in both directions.');
        $this->actingAs($woman)->get('/members/'.$noKids->profile->public_id)->assertNotFound();
        $this->assertSame('not_eligible', app(IntroductionService::class)->sendBlocker($noKids, $woman)?->reason);

        // A deal breaker never fails on missing data.
        DB::table('member_answers')->where(['user_id' => $noKids->id, 'question_id' => Question::where('key', 'children.want')->value('id')])->delete();
        DB::table('member_compatibility_vectors')->where('user_id', $noKids->id)->delete();
        $this->travel(2)->seconds();
        DB::table('member_profiles')->where('user_id', $noKids->id)->update(['matching_updated_at' => now()]);
        $this->assertContains($noKids->id, $this->ids($woman));

        // Without importance 4 the same difference is something to discuss, not an exclusion.
        $this->storeAnswer($noKids, 'children.want', null, ['self' => 'no', 'expectation' => ['no']]);
        $this->storeAnswer($woman, 'children.want', null, ['self' => 'yes', 'expectation' => ['yes'], 'importance' => 3]);
        $this->assertContains($noKids->id, $this->ids($woman));
    }

    /** Lets a pair that answered only a few finance questions get a complete result. */
    private function lenientThresholds(): void
    {
        app(Settings::class)->set('compatibility.min_valid_domains', 1);
        app(Settings::class)->set('compatibility.min_weight_share_pct', 10);
        QuestionnaireDomain::query()->update(['min_coverage_pct' => 10, 'min_comparable' => 1]);
    }

    public function test_reports_are_stored_reused_and_kept_as_history(): void
    {
        $this->lenientThresholds();
        $woman = $this->completeMember(gender: 'female');
        $man = $this->completeMember(gender: 'male');
        foreach (['finance.living_standard' => 'moderate', 'finance.gifts_occasions' => 'modest', 'finance.luxury' => 'sometimes'] as $key => $value) {
            $this->storeAnswer($woman, $key, $value);
            $this->storeAnswer($man, $key, $value);
        }

        $assessment = app(AssessmentService::class);
        $first = $assessment->report($woman, $man);
        $this->assertSame('complete', $first->status);
        $this->assertSame($first->id, $assessment->report($man, $woman)->id, 'Unchanged inputs reuse the stored result, whoever asks.');
        $this->assertSame(app(AssessmentService::class)->rulesetHash(), $first->ruleset_hash, 'Each result names the rules it was computed under.');
        $this->assertGreaterThan(0, $first->domains()->count());

        $this->travel(2)->seconds();
        $this->storeAnswer($man, 'finance.living_standard', 'comfortable');
        $second = $assessment->report($woman, $man);
        $this->assertNotSame($first->id, $second->id);
        $this->assertNotNull($first->fresh()->superseded_at, 'The earlier result is kept as history.');
        $this->assertLessThan($first->overall_score, $second->overall_score);

        $this->expectException(LogicException::class);
        $first->fresh()->update(['overall_score' => 1]);
    }

    public function test_explanations_never_reveal_answers_or_name_sensitive_topics(): void
    {
        $this->lenientThresholds();
        $woman = $this->completeMember(gender: 'female');
        $man = $this->completeMember(gender: 'male');
        $this->storeAnswer($woman, 'values.religious_practice', null, ['self' => 'central', 'expectation' => ['central', 'important'], 'importance' => 3]);
        $this->storeAnswer($man, 'values.religious_practice', null, ['self' => 'not_part', 'expectation' => ['not_part', 'personal']]);
        $this->storeAnswer($woman, 'finance.living_standard', 'moderate');
        $this->storeAnswer($man, 'finance.living_standard', 'moderate');

        $assessment = app(AssessmentService::class);
        $view = $assessment->present($assessment->report($woman, $man), $woman);
        $text = json_encode($view, JSON_UNESCAPED_UNICODE);

        $this->assertStringContainsString('یکی از موضوعات حوزهٔ «ارزش‌ها، باورها و اصول زندگی»', $text);
        $this->assertStringNotContainsString('سبک زندگی دینی', $text, 'Sensitive topics are never named.');
        foreach (['محور زندگی من است', 'بخشی از برنامهٔ روزمره‌ام نیست', 'متوسط و متعارف'] as $rawAnswer) {
            $this->assertStringNotContainsString($rawAnswer, $text);
        }
        $this->assertContains('در موضوع «سطح هزینهٔ زندگی» دیدگاه‌های نزدیکی دارید.', $view['strengths']);
    }

    public function test_profile_page_shows_the_detailed_report_and_shared_answers_only_after_acceptance(): void
    {
        $woman = $this->completeMember(gender: 'female');
        $man = $this->completeMember(gender: 'male');
        $weekend = 'یک آخر هفتهٔ دلخواه برای شما شامل چیست؟ (حداکثر سه مورد)';
        $answer = $this->storeAnswer($man, 'leisure.ideal_weekend', ['nature', 'friends']);
        $answer->forceFill(['shared' => true])->save();

        $html = $this->actingAs($woman)->get('/members/'.$man->profile->public_id)->assertOk()->getContent();
        $this->assertStringContainsString('هم‌خوانی تفصیلی', $html);
        $this->assertStringContainsString('تشخیص، پیش‌بینی یا تضمین موفقیت ازدواج نیست', $html);
        $this->assertStringNotContainsString($weekend, $html, 'Shared answers need an accepted introduction.');

        (new IntroductionRequest)->forceFill(['sender_id' => $woman->id, 'recipient_id' => $man->id, 'status' => 'accepted', 'expires_at' => now()->addWeek(),
            'active_pair_key' => min($woman->id, $man->id).':'.max($woman->id, $man->id)])->save();
        $this->actingAs($woman)->get('/members/'.$man->profile->public_id)->assertOk()->assertSee($weekend);

        $answer->forceFill(['shared' => false])->save();
        $this->actingAs($woman)->get('/members/'.$man->profile->public_id)->assertOk()->assertDontSee($weekend);
    }

    public function test_requests_need_the_basic_questionnaire(): void
    {
        $woman = $this->ready('female');
        $man = $this->ready('male');
        DB::table('member_answers')->where(['user_id' => $man->id, 'question_id' => Question::where('key', 'residence.migration')->value('id')])->delete();

        $this->assertSame('questionnaire', app(IntroductionService::class)->sendBlocker($man, $woman)?->reason);
        $this->actingAs($man)->get('/members/'.$woman->profile->public_id)->assertSee('پرسشنامهٔ پایه');

        app(Settings::class)->set('compatibility.basic_required_for_requests', false);
        $this->assertNull(app(IntroductionService::class)->sendBlocker($man, $woman));
    }

    public function test_counselors_and_family_never_see_sensitive_or_private_answers(): void
    {
        $member = $this->completeMember();
        $this->storeAnswer($member, 'life_priority', 'family');
        $this->storeAnswer($member, 'values.religious_practice', 'central');
        $this->storeAnswer($member, 'children.fertility_paths', ['adoption']);   // private

        $shown = collect(app(AnswerPresenter::class)->visibleTo($member->id, 'consented'))->pluck(0)->implode(' | ');
        $this->assertStringContainsString('مهم‌ترین اولویت زندگی‌تان', $shown);
        $this->assertStringNotContainsString('فرایض', $shown);
        $this->assertStringNotContainsString('فرزندآوری به‌طور طبیعی', $shown);
        $this->assertStringNotContainsString('فرایض', collect(app(AnswerPresenter::class)->visibleTo($member->id, 'profile'))->pluck(0)->implode(' '));
    }

    public function test_deleting_an_account_erases_answers_history_vectors_consents_and_reports(): void
    {
        $woman = $this->completeMember(gender: 'female');
        $man = $this->completeMember(gender: 'male');
        $this->storeAnswer($woman, 'finance.luxury', 'like');
        $this->storeAnswer($woman, 'finance.luxury', 'sometimes');
        DB::table('member_answer_history')->insert(['user_id' => $woman->id, 'question_id' => Question::where('key', 'finance.luxury')->value('id'), 'revision' => 1, 'payload' => Crypt::encryptString('[]'), 'answered_at' => now(), 'replaced_at' => now()]);
        MemberSensitiveConsent::create(['user_id' => $woman->id, 'questionnaire_domain_id' => QuestionnaireDomain::where('key', 'values')->value('id'), 'consented_at' => now()]);
        app(AssessmentService::class)->report($woman, $man);
        $this->assertSame(1, CompatibilityCalculation::count());

        app(AccountAnonymiser::class)->anonymise($woman->fresh());

        foreach (['member_answers', 'member_answer_history', 'member_compatibility_vectors', 'member_sensitive_consents', 'member_questionnaire_progress'] as $table) {
            $this->assertSame(0, DB::table($table)->where('user_id', $woman->id)->count(), $table);
        }
        $this->assertSame(0, CompatibilityCalculation::count());
    }
}
