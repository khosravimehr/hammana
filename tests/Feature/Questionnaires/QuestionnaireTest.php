<?php

namespace Tests\Feature\Questionnaires;

use App\Modules\Admin\Livewire\QuestionnaireEditor;
use App\Modules\Questionnaires\Enums\VersionStatus;
use App\Modules\Questionnaires\Livewire\QuestionnaireForm;
use App\Modules\Questionnaires\Livewire\QuestionnaireList;
use App\Modules\Questionnaires\Models\MemberAnswer;
use App\Modules\Questionnaires\Models\MemberAnswerHistory;
use App\Modules\Questionnaires\Models\MemberQuestionnaireProgress;
use App\Modules\Questionnaires\Models\Question;
use App\Modules\Questionnaires\Models\Questionnaire;
use App\Modules\Questionnaires\Models\QuestionnaireDomain;
use App\Modules\Questionnaires\Models\QuestionVersion;
use App\Modules\Questionnaires\Services\AssessmentReports;
use App\Modules\Questionnaires\Services\QuestionnaireAuthoring;
use Database\Seeders\Bank\BankLoader;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class QuestionnaireTest extends TestCase
{
    private function questionnaire(string $key): Questionnaire
    {
        return Questionnaire::where('key', $key)->firstOrFail();
    }

    private function stored(int $userId, string $key): ?array
    {
        return MemberAnswer::where(['user_id' => $userId, 'question_id' => Question::where('key', $key)->value('id')])->first()?->payload;
    }

    public function test_every_bank_key_is_published_once_in_its_intended_questionnaire(): void
    {
        $published = \Illuminate\Support\Facades\DB::table('questionnaire_version_items as item')
            ->join('questionnaire_versions as v', 'v.id', '=', 'item.questionnaire_version_id')
            ->join('questionnaires as form', 'form.id', '=', 'v.questionnaire_id')
            ->join('question_versions as version', 'version.id', '=', 'item.question_version_id')
            ->join('questions as question', 'question.id', '=', 'version.question_id')
            ->where('v.status', 'published')
            ->get(['question.key as question_key', 'form.key as form_key'])->groupBy('question_key');
        foreach (BankLoader::domains() as $domain) {
            foreach ($domain['questions'] as $question) {
                $expected = $question['basic'] ? 'basic' : 'domain.'.$domain['domain']['key'];
                $this->assertSame([$expected], $published->get($question['key'], collect())->pluck('form_key')->all(), $question['key']);
            }
        }
    }

    public function test_bank_has_eighteen_domains_and_280_fully_specified_questions(): void
    {
        $this->assertSame(18, QuestionnaireDomain::count());
        $bank = collect(BankLoader::domains())->flatMap(fn ($d) => $d['questions']);
        $this->assertCount(280, $bank);
        $this->assertSame(280, $bank->pluck('key')->unique()->count());

        $published = Questionnaire::where('key', 'like', 'domain.%')->whereHas('versions', fn ($q) => $q->where('status', 'published'))->count();
        $this->assertSame(18, $published);
        foreach ($bank as $q) {
            $this->assertNotEmpty($q['purpose'], "{$q['key']} explains why it is asked.");
            $this->assertNotEmpty($q['subdomain'], "{$q['key']} has a subdomain.");
            if ($q['dealbreaker']) {
                $this->assertContains('importance', $q['facets'], $q['key']);
                $this->assertContains($q['domain'], ['values', 'future', 'finance', 'children', 'family', 'career', 'residence', 'commitment'], $q['key']);
            }
        }
        // Health, culture (dress, ethnicity, language) never allow a hard constraint.
        $this->assertFalse(QuestionnaireDomain::where('key', 'health')->value('hard_constraints_allowed'));
        $this->assertFalse(QuestionnaireDomain::where('key', 'culture')->value('hard_constraints_allowed'));
        // Free text never scores.
        $this->assertSame(0, QuestionVersion::whereIn('type', ['text', 'longtext'])->where('affects_score', true)->count());
    }

    public function test_range_has_one_specific_error_and_clears_it_after_correction(): void
    {
        $member = $this->member();
        $form = Livewire::actingAs($member)->test(QuestionnaireForm::class, ['questionnaire' => $this->questionnaire('basic')]);
        $field = 'answers.pref_age_range.expectation';
        $page = collect(range(1, 8))->first(fn ($n) => str_contains($form->set('page', $n)->html(), $field.'.min'));
        $this->assertNotNull($page);
        $form->set($field.'.min', '۲۵');
        $this->assertSame(1, substr_count($form->html(), 'مقدار «تا» را وارد کنید.'));
        $form->set($field.'.max', '۲۰')->assertSee('مقدار «تا» باید برابر با «از» یا بیشتر از آن باشد.');
        $form->set($field.'.min', '');
        $this->assertSame(1, substr_count($form->html(), 'مقدار «از» را وارد کنید.'));
        $form->set($field.'.min', '۲۰')->assertHasNoErrors();
        $this->assertSame(['min' => 20, 'max' => 20], $this->stored($member->id, 'pref_age_range')['expectation']);
    }

    public function test_hub_lists_basic_first_then_domains_with_time_and_progress(): void
    {
        $member = $this->member();
        $this->actingAs($member)->get(route('questionnaires.index'))->assertOk()
            ->assertSeeInOrder(['شناخت و ترجیحات پایه', 'شخصیت و ویژگی‌های فردی', 'علایق و اوقات فراغت'])
            ->assertSee('موضوع حساس')
            ->assertSee('دقیقه');
    }

    public function test_every_facet_is_saved_automatically_and_validated(): void
    {
        $member = $this->member();
        $form = Livewire::actingAs($member)->test(QuestionnaireForm::class, ['questionnaire' => $this->questionnaire('basic')]);

        $form->set('answers.finance__income_management.preference', 'joint_plus_own')->assertHasNoErrors();
        $this->assertSame(['preference' => 'joint_plus_own'], $this->stored($member->id, 'finance.income_management'));

        $form->set('answers.finance__income_management.importance', '3')->set('answers.finance__income_management.flexibility', '1');
        $this->assertSame(['preference' => 'joint_plus_own', 'importance' => 3, 'flexibility' => 1], $this->stored($member->id, 'finance.income_management'));

        $form->set('answers.finance__income_management.preference', 'not-an-option')->assertHasErrors('answers.finance__income_management.preference');
        $form->set('answers.finance__income_management.preference', 'all_joint')->set('answers.finance__income_management.importance', '4')
            ->assertHasErrors('answers.finance__income_management.importance');   // this question does not allow "non-negotiable"
        $form->set('answers.finance__income_management.importance', '3');
        $this->assertSame('all_joint', $this->stored($member->id, 'finance.income_management')['preference']);

        // "Undecided" replaces the value.
        $form->set('answers.finance__income_management.undecided', true);
        $this->assertSame(['undecided' => true], array_intersect_key($this->stored($member->id, 'finance.income_management'), ['undecided' => 1, 'preference' => 1]));
    }

    public function test_answers_are_encrypted_and_every_revision_is_kept(): void
    {
        $member = $this->member();
        $form = Livewire::actingAs($member)->test(QuestionnaireForm::class, ['questionnaire' => $this->questionnaire('domain.finance')]);
        $form->set('answers.finance__living_standard.preference', 'simple')
            ->set('answers.finance__living_standard.preference', 'moderate')
            ->set('answers.finance__living_standard.preference', 'comfortable');

        $raw = DB::table('member_answers')->where('user_id', $member->id)->value('payload');
        $this->assertStringNotContainsString('comfortable', $raw);

        $answer = MemberAnswer::where('user_id', $member->id)->sole();
        $this->assertSame(3, $answer->revision);
        $history = MemberAnswerHistory::where('user_id', $member->id)->orderBy('revision')->get();
        $this->assertSame([['preference' => 'simple'], ['preference' => 'moderate']], $history->pluck('payload')->all());

        $this->expectException(LogicException::class);
        $history->first()->update(['revision' => 9]);
    }

    public function test_conditional_questions_follow_the_members_own_answers(): void
    {
        $member = $this->member();
        $timing = 'دوست دارید چه مدت بعد از ازدواج فرزنددار شوید؟';
        $form = Livewire::actingAs($member)->test(QuestionnaireForm::class, ['questionnaire' => $this->questionnaire('basic')]);
        $pageOf = fn () => collect(range(1, 6))->first(fn ($p) => str_contains($form->set('page', $p)->html(), 'آیا دوست دارید در آینده فرزند داشته باشید؟'));
        $form->set('page', $pageOf());
        $form->assertDontSee($timing);

        $form->set('answers.children__want.self', 'yes')->assertSee($timing);
        $form->set('answers.children__want.self', 'no')->assertDontSee($timing);
    }

    public function test_incomplete_questionnaires_resume_and_finish_only_with_required_answers(): void
    {
        $member = $this->member();
        $basic = $this->questionnaire('basic');
        $form = Livewire::actingAs($member)->test(QuestionnaireForm::class, ['questionnaire' => $basic]);
        $form->set('answers.finance__income_management.preference', 'all_joint')->call('finish');
        $this->assertNotEmpty($form->get('missingRequired'));
        $progress = MemberQuestionnaireProgress::where('user_id', $member->id)->where('questionnaire_version_id', $basic->current_version_id)->sole();
        $this->assertSame('in_progress', $progress->status);
        $this->assertSame(1, $progress->answered_count);

        // Coming back later shows the saved answers.
        Livewire::actingAs($member)->test(QuestionnaireForm::class, ['questionnaire' => $basic])
            ->assertSet('answers.finance__income_management.preference', 'all_joint');

        $this->answerBasicQuestionnaire($member);
        Livewire::actingAs($member)->test(QuestionnaireForm::class, ['questionnaire' => $basic])->call('finish')->assertRedirect(route('questionnaires.index'));
        $this->assertSame('completed', $progress->fresh()->status);
    }

    public function test_sensitive_domains_ask_for_consent_and_revoking_deletes_the_answers(): void
    {
        $member = $this->member();
        $values = QuestionnaireDomain::where('key', 'values')->firstOrFail();
        $form = Livewire::actingAs($member)->test(QuestionnaireForm::class, ['questionnaire' => $this->questionnaire('domain.values')])
            ->assertSee('پیش از شروع این بخش')->assertDontSee('انجام فرایض و آداب دینی');

        $form->set('answers.values__religious_practice.self', 'important')->assertHasErrors('answers.values__religious_practice.self');
        $this->assertNull($this->stored($member->id, 'values.religious_practice'));

        $form->call('grantConsent', $values->id)->assertSee('انجام فرایض و آداب دینی')
            ->set('answers.values__religious_practice.self', 'important')->assertHasNoErrors();
        $this->assertSame('important', $this->stored($member->id, 'values.religious_practice')['self']);

        Livewire::actingAs($member)->test(QuestionnaireList::class)->call('revokeConsent', $values->id)->assertSee('پس گرفته شد');
        $this->assertNull($this->stored($member->id, 'values.religious_practice'));
        $this->assertSame(0, MemberAnswerHistory::where('user_id', $member->id)->count());
    }

    public function test_non_negotiable_answers_show_their_consequence_and_are_listed(): void
    {
        $member = $this->member();
        $form = Livewire::actingAs($member)->test(QuestionnaireForm::class, ['questionnaire' => $this->questionnaire('basic')]);
        $form->set('page', collect(range(1, 8))->first(fn ($p) => str_contains($form->set('page', $p)->html(), 'آیا دوست دارید در آینده فرزند داشته باشید؟')));
        $form->set('answers.children__want.self', 'yes')
            ->set('answers.children__want.expectation', ['yes', 'probably'])
            ->set('answers.children__want.importance', '4')
            ->assertHasNoErrors()
            ->assertSee('به شما پیشنهاد نمی‌شوند و شما هم به آن‌ها پیشنهاد نمی‌شوید');

        Livewire::actingAs($member)->test(QuestionnaireList::class)->assertSee('موارد غیرقابل‌مذاکرهٔ شما')->assertSee('فرزندآوری');
    }

    public function test_ranking_and_numeric_answers(): void
    {
        $member = $this->member();
        $form = Livewire::actingAs($member)->test(QuestionnaireForm::class, ['questionnaire' => $this->questionnaire('domain.future')]);
        $initial = $form->get('answers.future__priorities_5y.preference');
        $form->call('moveRank', 'future__priorities_5y', 1, -1);
        $this->assertSame([$initial[1], $initial[0], ...array_slice($initial, 2)], $this->stored($member->id, 'future.priorities_5y')['preference']);

        $roles = Livewire::actingAs($member)->test(QuestionnaireForm::class, ['questionnaire' => $this->questionnaire('basic')]);
        $roles->set('answers.roles__housework_share.preference', '۷۰')->assertHasNoErrors();
        $this->assertSame(70, $this->stored($member->id, 'roles.housework_share')['preference']);
        $roles->set('answers.roles__housework_share.preference', '150')->assertHasErrors('answers.roles__housework_share.preference');
    }

    public function test_published_versions_are_frozen_and_changes_create_new_versions(): void
    {
        $admin = $this->staff('administrator');
        $member = $this->member();
        $finance = $this->questionnaire('domain.finance');
        $published = $finance->publishedVersion;
        $question = Question::where('key', 'finance.luxury')->firstOrFail();
        $this->storeAnswer($member, 'finance.luxury', 'like');

        // Published content cannot be edited.
        try {
            $published->update(['change_summary' => 'x']);
            $this->fail('Published versions must be immutable.');
        } catch (LogicException) {
        }
        $this->expectsFrozen(fn () => $question->currentVersion->update(['title' => 'x']));

        $editor = Livewire::actingAs($admin)->test(QuestionnaireEditor::class, ['questionnaire' => $finance])->call('createDraft');
        $editor->call('editQuestion', $question->current_version_id)
            ->set('q.title', 'هزینه کردن برای کالاهای برند و لوکس را چطور می‌بینید؟ (بازنویسی)')->call('saveQuestion')->assertHasNoErrors();
        $editor->set('publishSummary', 'بازنویسی یک پرسش')->call('publish')->assertHasNoErrors();

        $question->refresh();
        $this->assertSame(2, $question->currentVersion->version, 'Editing a frozen question created version 2.');
        $this->assertSame(VersionStatus::Archived, $published->fresh()->status);
        $this->assertFalse(MemberAnswer::where('user_id', $member->id)->where('question_id', $question->id)->value('needs_reconfirmation'), 'Wording changes keep answers valid.');

        // A change of meaning (new option) asks members to confirm again.
        $editor = Livewire::actingAs($admin)->test(QuestionnaireEditor::class, ['questionnaire' => $finance])->call('createDraft');
        $editor->call('editQuestion', $question->current_version_id)->call('addOption')
            ->set('options.3', ['value' => 'gifts_only', 'label' => 'فقط برای هدیه', 'ordinal' => '', 'description' => ''])
            ->call('saveQuestion')->assertHasNoErrors()
            ->set('publishSummary', 'گزینهٔ تازه')->call('publish');
        $this->assertTrue(MemberAnswer::where('user_id', $member->id)->where('question_id', $question->id)->value('needs_reconfirmation'));
        $this->assertSame(3, $question->fresh()->currentVersion->version);
        $this->assertSame(1, DB::table('question_versions')->where('question_id', $question->id)->where('version', 1)->count(), 'Old versions are kept for history.');

        // The member confirms again from the questionnaire.
        Livewire::actingAs($member)->test(QuestionnaireForm::class, ['questionnaire' => $finance])->call('confirmAnswer', 'finance__luxury');
        $this->assertFalse(MemberAnswer::where('user_id', $member->id)->where('question_id', $question->id)->value('needs_reconfirmation'));
    }

    private function expectsFrozen(callable $change): void
    {
        try {
            $change();
            $this->fail('Frozen content must not change.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_drafts_are_validated_before_publishing(): void
    {
        $admin = $this->staff('administrator');
        $authoring = app(QuestionnaireAuthoring::class);
        $q = $authoring->createQuestionnaire(['key' => 'domain.extra', 'title' => 'بخش آزمایشی', 'domain' => 'leisure'], $admin);
        $draft = $authoring->draftFor($q, $admin);
        $authoring->addQuestion($draft, ['key' => 'leisure.extra_one', 'domain' => 'leisure', 'type' => 'single', 'title' => 'پرسش آزمایشی تازه؟', 'purpose' => 'برای آزمون اعتبارسنجی',
            'facets' => ['self'], 'options' => [['a', 'الف']], 'rules' => [], 'affects_score' => true]);

        $problems = $authoring->problems($draft->fresh());
        $this->assertNotEmpty(array_filter($problems, fn ($p) => str_contains($p, 'دست‌کم دو گزینه')));
        $this->assertNotEmpty(array_filter($problems, fn ($p) => str_contains($p, 'قاعدهٔ تطبیق ندارد')));

        Livewire::actingAs($admin)->test(QuestionnaireEditor::class, ['questionnaire' => $q])
            ->set('publishSummary', 'انتشار آزمایشی')->call('publish')->assertHasErrors('publishSummary');
        $this->assertSame(VersionStatus::Draft, $draft->fresh()->status);
    }

    public function test_admin_reports_withhold_small_groups_and_sensitive_breakdowns(): void
    {
        $faith = Question::with('currentVersion.options')->where('key', 'values.religious_practice')->first()->currentVersion->options->pluck('value');
        foreach (range(1, 12) as $i) {
            $user = $this->member();
            // 11 morning people and one night owl: the lone answer must not be identifiable.
            $this->storeAnswer($user, 'lifestyle.chronotype', $i === 12 ? 'night' : 'morning', ['self' => $i === 12 ? 'night' : 'morning', 'importance' => $i <= 3 ? 4 : 2]);
            $this->storeAnswer($user, 'values.religious_practice', $faith[$i % 2]);
            if ($i <= 5) {
                $this->storeAnswer($user, 'lifestyle.eating_out', Question::with('currentVersion.options')->where('key', 'lifestyle.eating_out')->first()->currentVersion->options->first()->value);
            }
        }

        $report = collect(app(AssessmentReports::class)->build(fresh: true)['questions'])->keyBy('title');
        $title = fn (string $key) => Question::with('currentVersion')->where('key', $key)->first()->currentVersion->title;

        $chronotype = $report[$title('lifestyle.chronotype')];
        $this->assertSame(12, $chronotype['answers']);
        $this->assertNull($chronotype['deal_breakers'], 'Three deal breakers are fewer than 10 and are withheld.');
        $percents = collect($chronotype['breakdown'])->pluck('percent', 'label');
        $this->assertSame(92, $percents->first());
        $this->assertNull($percents->last(), 'The single night owl is not shown.');

        $faithRow = $report[$title('values.religious_practice')];
        $this->assertTrue($faithRow['sensitive']);
        $this->assertSame([], $faithRow['breakdown'], 'Sensitive questions are never broken down.');

        $this->assertNull($report[$title('lifestyle.eating_out')]['answers'], 'Five answers are fewer than 10 and are withheld.');
    }

    public function test_questionnaire_administration_requires_permission(): void
    {
        $member = $this->member();
        $finance = $this->questionnaire('domain.finance');
        foreach ([route('admin.questionnaires.index'), route('admin.questionnaires.edit', $finance), route('admin.questionnaires.preview', $finance), route('admin.questionnaire-domains'), route('admin.compatibility-reports')] as $url) {
            $this->actingAs($member)->get($url)->assertForbidden();
        }

        $admin = $this->staff('administrator');
        $this->actingAs($admin)->get(route('admin.questionnaires.preview', $finance))->assertOk()->assertSee('سطح هزینهٔ زندگی مشترک را بیشتر چطور تصور می‌کنید؟');
        $this->actingAs($admin)->get(route('admin.questionnaire-domains'))->assertOk()->assertSee('ارزش‌ها، باورها و اصول زندگی');
        $this->actingAs($admin)->get(route('admin.compatibility-reports'))->assertOk()->assertSee('کمتر از');

        // Managing without the publish permission cannot publish.
        $editorOnly = $this->staff('support_operator');
        $editorOnly->givePermissionTo('questionnaires.manage', 'admin.access');
        Livewire::actingAs($editorOnly)->test(QuestionnaireEditor::class, ['questionnaire' => $finance])->call('createDraft')
            ->set('publishSummary', 'تلاش بدون مجوز')->call('publish')->assertForbidden();

        // Staff cannot answer member questionnaires.
        $this->actingAs($admin)->get(route('questionnaires.show', $finance))->assertForbidden();
    }
}
