<?php

namespace Tests\Feature\Questionnaires;

use App\Models\User;
use App\Modules\Admin\Livewire\QuestionnaireEditor;
use App\Modules\Introductions\Models\IntroductionRequest;
use App\Modules\Questionnaires\Livewire\QuestionnaireForm;
use App\Modules\Questionnaires\Livewire\QuestionnaireReview;
use App\Modules\Questionnaires\Models\MemberAnswer;
use App\Modules\Questionnaires\Models\MemberQuestionnaireProgress;
use App\Modules\Questionnaires\Models\Question;
use App\Modules\Questionnaires\Models\Questionnaire;
use App\Modules\Questionnaires\Models\QuestionnaireAssignment;
use App\Modules\Questionnaires\Models\QuestionnaireDomain;
use App\Modules\Questionnaires\Services\MemberBank;
use App\Modules\Questionnaires\Services\MemberQuestionnaires;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/** «پرسشنامه‌های من»: the member-panel side of the questionnaire system, end to end. */
class MemberQuestionnairesTest extends TestCase
{
    private function questionnaire(string $key): Questionnaire
    {
        return Questionnaire::where('key', $key)->firstOrFail();
    }

    private function card(User $user, string $key): ?array
    {
        return collect(app(MemberQuestionnaires::class)->overview($user)['cards'])->first(fn ($c) => $c['questionnaire']->key === $key);
    }

    /** Question keys on the first page of a questionnaire, as members see it. */
    private function firstPageKeys(Questionnaire $q): array
    {
        $bank = app(MemberBank::class);
        $version = $bank->publishedVersions()->firstWhere('questionnaire_id', $q->id);
        $items = $bank->items($version);
        $first = MemberBank::pageOf($version, $items[0])['key'];

        return collect($items)->filter(fn ($i) => MemberBank::pageOf($version, $i)['key'] === $first)->pluck('key')->all();
    }

    private function answerPlausibly(User $user, string $key): void
    {
        $v = Question::with('currentVersion.options')->where('key', $key)->firstOrFail()->currentVersion;
        $first = $v->options->first()?->value;
        $value = match ($v->type->value) {
            'multiple' => [$first], 'ranking' => $v->options->pluck('value')->all(), 'boolean' => true,
            'scale', 'number' => (int) ($v->min ?? 1), 'range' => ['min' => (int) ($v->min ?? 1), 'max' => (int) ($v->max ?? 5)],
            default => $first,
        };
        $this->storeAnswer($user, $key, $value);
    }

    public function test_members_see_my_questionnaires_in_the_main_menu_and_staff_do_not(): void
    {
        $member = $this->member();
        $html = $this->actingAs($member)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('پرسشنامه‌های من', $html);
        $this->assertStringContainsString('href="'.route('questionnaires.index').'"', $html);
        $this->assertStringContainsString('data-dashboard-questionnaires', $html);

        $staff = $this->staff('support_operator');
        $this->actingAs($staff)->get(route('questionnaires.index'))->assertForbidden();
        $this->post(route('logout'));
        $this->get(route('questionnaires.index'))->assertRedirect(route('login'));
    }

    public function test_overview_lists_published_active_questionnaires_with_their_details(): void
    {
        $member = $this->member();
        $hidden = $this->questionnaire('domain.health');
        $hidden->update(['is_active' => false]);

        $page = $this->actingAs($member)->get(route('questionnaires.index'))->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('پرسشنامه‌های من')
            ->assertSeeInOrder(['شناخت و ترجیحات پایه', 'شخصیت و ویژگی‌های فردی'])
            ->assertSee('شروع نشده')->assertSee('زمان تقریبی')->assertSee('آخرین تغییر')->assertSee('پرسش‌ها')
            ->assertSee('وضعیت تحلیل هم‌خوانی')
            ->assertDontSee($hidden->title);

        // Drafts never reach members: a questionnaire without a published version is not listed.
        $draftOnly = Questionnaire::create(['key' => 'draft.only', 'title' => 'پرسشنامهٔ آزمایشی پیش‌نویس', 'kind' => 'assessment', 'is_active' => true]);
        $this->actingAs($member)->get(route('questionnaires.index'))->assertDontSee($draftOnly->title);
        $this->actingAs($member)->get(route('questionnaires.show', $draftOnly))->assertNotFound();

        $card = $this->card($member, 'domain.finance');
        $this->assertSame('ارزیابی تفصیلی', $card['category']);
        $this->assertSame('نگرش مالی و انتظارات اقتصادی', $card['domain']->title);
        $this->assertSame('not_started', $card['status']);
        $this->assertGreaterThan(0, $card['total']);
        $this->assertNull($card['updated_at']);
    }

    public function test_starting_answering_leaving_and_resuming_where_the_member_left_off(): void
    {
        $member = $this->member();
        $lifestyle = $this->questionnaire('domain.lifestyle');

        $this->actingAs($member)->get(route('questionnaires.show', $lifestyle))->assertOk()->assertSee('گام ۱ از')->assertSee('اطلاعات مربوط به خودم');
        $form = Livewire::actingAs($member)->test(QuestionnaireForm::class, ['questionnaire' => $lifestyle])->assertSet('page', 1);
        $form->set('answers.lifestyle__chronotype.self', 'night')->assertHasNoErrors();
        // Moving to another page brings the browser back to the top; staying on the same page does not.
        $form->call('goTo', 2)->assertDispatched('questionnaire-page-changed')->call('goTo', 2)->assertNotDispatched('questionnaire-page-changed')->call('goTo', 1);
        $this->assertSame('night', MemberAnswer::where('user_id', $member->id)->sole()->payload['self']);
        $this->assertSame('in_progress', $this->card($member, 'domain.lifestyle')['status']);

        // Answer the rest of page 1, then "come back later": the form opens on the first unanswered page.
        foreach ($this->firstPageKeys($lifestyle) as $key) {
            if ($key !== 'lifestyle.chronotype') {
                $this->answerPlausibly($member, $key);
            }
        }
        Livewire::actingAs($member)->test(QuestionnaireForm::class, ['questionnaire' => $lifestyle])
            ->assertSet('page', 2)->assertSet('answers.lifestyle__chronotype.self', 'night');

        $this->actingAs($member)->get(route('questionnaires.index'))->assertSee('در حال پاسخ')->assertSee('پرسشنامهٔ نیمه‌کاره');
    }

    public function test_completion_percentages_follow_conditional_questions(): void
    {
        $member = $this->member();
        $card = $this->card($member, 'basic');
        $this->assertSame(0, $card['percent']);
        $withoutTiming = $card['total'];

        // Wanting children reveals the timing question, so the denominator grows by one…
        $this->storeAnswer($member, 'children.want', 'yes');
        $card = $this->card($member, 'basic');
        $this->assertSame($withoutTiming + 1, $card['total']);
        $this->assertSame(1, $card['answered']);
        $this->assertSame((int) floor(100 / $card['total']), $card['percent']);

        // …and "no" hides it again.
        $this->storeAnswer($member, 'children.want', 'no');
        $this->assertSame($withoutTiming, $this->card($member, 'basic')['total']);

        $this->answerBasicQuestionnaire($member);
        $card = $this->card($member, 'basic');
        $progress = MemberQuestionnaireProgress::where(['user_id' => $member->id, 'questionnaire_version_id' => $card['version']->id])->sole();
        $this->assertSame((int) floor(100 * $progress->answered_count / $progress->visible_count), $card['percent']);
        $this->assertSame(0, $card['required_left']);
        $this->assertNotNull($card['updated_at']);
    }

    public function test_review_shows_own_answers_with_self_and_expectations_apart(): void
    {
        $member = $this->member();
        $basic = $this->questionnaire('basic');
        $this->storeAnswer($member, 'children.want', null, ['self' => 'yes', 'expectation' => ['yes', 'probably'], 'importance' => 3]);

        $html = $this->actingAs($member)->get(route('questionnaires.review', $basic))->assertOk()
            ->assertSee('مرور پاسخ‌ها')
            ->assertSee('اطلاعات مربوط به خودم')->assertSee('انتظارات من از همسر آینده')
            ->assertSee('خیلی مهم')->assertSee('بی‌پاسخ')
            ->getContent();
        // The self answer and the expectation are rendered in separate blocks.
        $this->assertMatchesRegularExpression('/data-facet-group="self".*?بله.*?data-facet-group="expectation"/s', $html);
    }

    public function test_members_can_only_see_and_change_their_own_answers(): void
    {
        $owner = $this->member();
        $other = $this->member();
        $lifestyle = $this->questionnaire('domain.lifestyle');
        $this->storeAnswer($owner, 'lifestyle.chronotype', 'night');
        $this->storeAnswer($owner, 'lifestyle.diet', null, ['self' => 'vegetarian', 'explanation' => 'یادداشت خصوصی مالک']);

        // The other member's form and review start empty and never show the owner's answers.
        Livewire::actingAs($other)->test(QuestionnaireForm::class, ['questionnaire' => $lifestyle])->assertSet('answers.lifestyle__chronotype.self', null);
        $this->actingAs($other)->get(route('questionnaires.review', $lifestyle))->assertOk()->assertDontSee('یادداشت خصوصی مالک');

        // Saving as the other member writes the other member's row only.
        Livewire::actingAs($other)->test(QuestionnaireForm::class, ['questionnaire' => $lifestyle])->set('answers.lifestyle__chronotype.self', 'morning');
        $this->assertSame('night', MemberAnswer::where(['user_id' => $owner->id])->whereHas('question', fn ($q) => $q->where('key', 'lifestyle.chronotype'))->sole()->payload['self']);
        $this->assertSame('morning', MemberAnswer::where(['user_id' => $other->id])->sole()->payload['self']);

        // The user is never a parameter: routes take only the questionnaire, and the component locks its ids.
        Livewire::actingAs($other)->test(QuestionnaireReview::class, ['questionnaire' => $lifestyle])->assertDontSee('یادداشت خصوصی مالک');
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($other)->test(QuestionnaireForm::class, ['questionnaire' => $lifestyle])->set('versionId', 999);
    }

    public function test_analysis_status_is_honest_about_missing_data_and_shows_results_after_an_introduction(): void
    {
        $woman = $this->completeMember(gender: 'female');
        $this->actingAs($woman)->get(route('questionnaires.index'))
            ->assertSee('data-readiness="not-ready"', false)->assertSee('هنوز اطلاعات کافی برای تحلیل کامل هم‌خوانی ندارید')
            ->assertSee('پاسخ بیشتر');

        app(Settings::class)->set('compatibility.min_valid_domains', 1);
        app(Settings::class)->set('compatibility.min_weight_share_pct', 10);
        QuestionnaireDomain::query()->update(['min_coverage_pct' => 10, 'min_comparable' => 1]);
        $man = $this->completeMember(gender: 'male');
        foreach ([$woman, $man] as $u) {
            $this->storeAnswer($u, 'lifestyle.chronotype', 'morning');
            $this->storeAnswer($u, 'lifestyle.sleep', Question::with('currentVersion.options')->where('key', 'lifestyle.sleep')->first()->currentVersion->options->first()->value);
        }
        $this->storeAnswer($man, 'lifestyle.diet', null, ['self' => 'vegetarian', 'explanation' => 'جملهٔ خصوصی او']);

        (new IntroductionRequest)->forceFill(['sender_id' => $woman->id, 'recipient_id' => $man->id, 'status' => 'accepted', 'expires_at' => now()->addWeek(),
            'responded_at' => now(), 'active_pair_key' => min($woman->id, $man->id).':'.max($woman->id, $man->id)])->save();

        $this->actingAs($woman)->get(route('questionnaires.index'))->assertOk()
            ->assertSee('data-readiness="ready"', false)
            ->assertSee('نتیجه با آشنایی‌های شما')->assertSee($man->first_name)->assertSee('data-result', false)
            ->assertDontSee('جملهٔ خصوصی او')->assertDontSee('گیاه‌خوار');
    }

    public function test_new_questionnaires_are_announced_until_the_member_opens_the_hub(): void
    {
        $member = $this->member();
        $member->forceFill(['questionnaires_seen_at' => now()])->save();
        $service = app(MemberQuestionnaires::class);
        $this->assertSame(0, $service->newCount($member));

        // Later, an administrator publishes a questionnaire.
        $this->travel(5)->minutes();
        $leisure = $this->questionnaire('domain.leisure');
        DB::table('questionnaire_versions')->where('id', $leisure->current_version_id)->update(['published_at' => now()]);
        MemberQuestionnaires::bumpEpoch();

        $this->assertSame(1, $service->newCount($member));
        $this->actingAs($member)->get(route('dashboard'))->assertSee('برای شما منتشر شده است');
        $this->actingAs($member)->get(route('questionnaires.index'))->assertSee('پرسشنامهٔ تازه برای شما')->assertSee('تازه');

        // Opening the hub marks it seen; starting it would too.
        $this->assertSame(0, $service->newCount($member->fresh()));
        $this->actingAs($member->fresh())->get(route('questionnaires.index'))->assertDontSee('پرسشنامهٔ تازه برای شما');
    }

    public function test_completing_a_questionnaire_confirms_and_marks_it_completed(): void
    {
        $member = $this->member();
        $this->answerBasicQuestionnaire($member);
        Livewire::actingAs($member)->test(QuestionnaireForm::class, ['questionnaire' => $this->questionnaire('basic')])
            ->call('finish')->assertRedirect(route('questionnaires.index'));
        $this->assertSame('completed', $this->card($member, 'basic')['status']);
        $this->actingAs($member)->get(route('questionnaires.index'))->assertSee('تکمیل‌شده')->assertSee('مرور پاسخ‌ها')->assertDontSee('پرسشنامه‌های الزامی');
    }

    public function test_admins_control_who_sees_a_questionnaire(): void
    {
        $admin = $this->staff('administrator');
        $woman = $this->completeMember(gender: 'female');
        $man = $this->completeMember(gender: 'male');
        $stress = $this->questionnaire('domain.stress');

        $editor = Livewire::actingAs($admin)->test(QuestionnaireEditor::class, ['questionnaire' => $stress])
            ->set('assign.audience', 'women')->set('assign.required', true)->call('addAssignment')->assertHasNoErrors();
        $this->assertDatabaseHas('questionnaire_assignments', ['questionnaire_id' => $stress->id, 'audience' => 'women', 'is_required' => true]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'questionnaire.assignment_added']);

        $this->assertTrue($this->card($woman, 'domain.stress')['required']);
        $this->assertNull($this->card($man, 'domain.stress'));
        $this->actingAs($man)->get(route('questionnaires.show', $stress))->assertNotFound();
        $this->actingAs($man)->get(route('questionnaires.review', $stress))->assertNotFound();

        // A specific member, by mobile; unknown members and bad dates are refused.
        $editor = Livewire::actingAs($admin)->test(QuestionnaireEditor::class, ['questionnaire' => $stress]);
        $editor->set('assign.audience', 'manual')->set('assign.member', 'nobody-here')->call('addAssignment')->assertHasErrors('assign.member');
        $editor->set('assign.member', $man->mobile)->set('assign.from', '1400/13/40')->call('addAssignment')->assertHasErrors('assign.from');
        $editor->set('assign.from', '')->call('addAssignment')->assertHasNoErrors();
        $this->assertNotNull($this->card($man, 'domain.stress'));

        // A window that has not opened yet hides it again.
        $row = QuestionnaireAssignment::where(['questionnaire_id' => $stress->id, 'audience' => 'manual'])->sole();
        $row->update(['available_from' => now()->addWeek()]);
        $this->assertNull($this->card($man, 'domain.stress'));

        // Removing every rule offers it to everyone again; the basic questionnaire cannot be restricted.
        foreach (QuestionnaireAssignment::where('questionnaire_id', $stress->id)->pluck('id') as $id) {
            $editor->call('removeAssignment', $id);
        }
        $this->assertNotNull($this->card($man, 'domain.stress'));
        Livewire::actingAs($admin)->test(QuestionnaireEditor::class, ['questionnaire' => $this->questionnaire('basic')])
            ->set('assign.audience', 'women')->call('addAssignment')->assertStatus(422);

        // Members cannot manage availability.
        $this->actingAs($woman)->get(route('admin.questionnaires.edit', $stress))->assertForbidden();
    }
}
