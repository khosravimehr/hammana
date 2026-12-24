<?php

namespace Tests\Feature\Members;

use App\Modules\Admin\Livewire\ProfileAttributeIndex;
use App\Modules\Members\Livewire\ProfileEditor;
use App\Modules\Members\Models\City;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Models\ProfileAttribute;
use App\Modules\Members\Models\ProfileAttributeValue;
use Livewire\Livewire;
use Morilog\Jalali\Jalalian;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    private function jalaliYearsAgo(int $years): int
    {
        return Jalalian::now()->getYear() - $years;
    }

    public function test_profile_page_is_for_members_only(): void
    {
        $this->get('/profile')->assertRedirect('/login');
        $this->actingAs($this->member())->get('/profile')->assertOk()->assertSee('اطلاعات پایه');
        $this->actingAs($this->staff('administrator'))->get('/profile')->assertForbidden();
    }

    public function test_member_completes_the_wizard_step_by_step(): void
    {
        $user = $this->member(['first_name' => 'مریم', 'last_name' => 'احمدی']);
        $city = City::where('name', 'شیراز')->firstOrFail();

        $component = Livewire::actingAs($user)->test(ProfileEditor::class)
            ->set('gender', 'female')
            ->set('birth_year', (string) $this->jalaliYearsAgo(27))
            ->set('birth_month', '4')
            ->set('birth_day', '21')
            ->set('marital_status', 'single')
            ->set('height_cm', '۱۶۵')
            ->call('saveBasics')
            ->assertHasNoErrors()
            ->assertSet('step', 2)
            ->set('province_id', (string) $city->province_id)
            ->set('city_id', (string) $city->id)
            ->set('education', 'master')
            ->set('occupation', 'معمار')
            ->call('saveLocation')
            ->assertHasNoErrors()
            ->assertSet('step', 3);

        $profile = MemberProfile::where('user_id', $user->id)->first();
        $this->assertSame(165, $profile->height_cm);
        $this->assertFalse($profile->isComplete(), 'Required attribute "smoking" is still missing.');

        $component->set('bio', 'به کتاب و طبیعت علاقه دارم.')
            ->set('extra.smoking', 'no')
            ->set('extra.languages', ['fa', 'en'])
            ->set('extra.has_children', '0')
            ->call('saveAbout')
            ->assertHasNoErrors()
            ->assertSet('step', 4);

        $this->assertTrue($profile->fresh()->isComplete());
        $this->assertSame(['fa', 'en'], ProfileAttributeValue::where(['user_id' => $user->id, 'profile_attribute_id' => ProfileAttribute::where('key', 'languages')->value('id')])->value('value'));
        $this->assertFalse(ProfileAttributeValue::where(['user_id' => $user->id, 'profile_attribute_id' => ProfileAttribute::where('key', 'has_children')->value('id')])->value('value'));
    }

    public function test_underage_and_impossible_dates_are_rejected(): void
    {
        $user = $this->member();
        $base = fn () => Livewire::actingAs($user)->test(ProfileEditor::class)
            ->set('gender', 'male')->set('marital_status', 'single')->set('height_cm', '175')
            ->set('birth_month', '1')->set('birth_day', '1');

        $base()->set('birth_year', (string) $this->jalaliYearsAgo(16))->call('saveBasics')->assertHasErrors('birth_year');
        // Mehr (month 7) has 30 days.
        $base()->set('birth_year', (string) $this->jalaliYearsAgo(30))->set('birth_month', '7')->set('birth_day', '31')->call('saveBasics')->assertHasErrors('birth_day');
        $this->assertNull(MemberProfile::where('user_id', $user->id)->value('birth_date'));
    }

    public function test_city_must_belong_to_the_province(): void
    {
        $tehran = City::where('name', 'تهران')->firstOrFail();
        $shiraz = City::where('name', 'شیراز')->firstOrFail();

        Livewire::actingAs($this->member())->test(ProfileEditor::class)
            ->set('step', 2)
            ->set('province_id', (string) $tehran->province_id)
            ->set('city_id', (string) $shiraz->id)
            ->set('education', 'bachelor')->set('occupation', 'معلم')
            ->call('saveLocation')
            ->assertHasErrors('city_id');
    }

    public function test_contact_details_are_not_allowed_in_free_text(): void
    {
        $component = Livewire::actingAs($this->member())->test(ProfileEditor::class)->set('step', 3)->set('extra.smoking', 'no');

        foreach (['شماره‌ام ۰۹۱۲ ۳۴۵ ۶۷۸۹ است', 'ایمیل: someone@example.com', 'پیج من @my_handle', 'www.example.ir', 'https://t.me/x'] as $text) {
            $component->set('bio', $text)->call('saveAbout')->assertHasErrors('bio');
        }

        $component->set('bio', 'متولد ۱۳۷۵ هستم و ۲ خواهر دارم.')->call('saveAbout')->assertHasNoErrors();
    }

    public function test_names_and_birth_date_are_locked_after_identity_verification(): void
    {
        $user = $this->completeMember(['first_name' => 'زهرا', 'last_name' => 'کریمی']);
        $this->verifyIdentity($user);

        Livewire::actingAs($user)->test(ProfileEditor::class)
            ->assertSee('قفل شده‌اند')
            ->set('first_name', 'سارا')
            ->call('saveBasics')
            ->assertHasErrors('first_name');

        $this->assertSame('زهرا', $user->fresh()->first_name);
    }

    public function test_making_an_attribute_required_reopens_completed_profiles(): void
    {
        $user = $this->completeMember();
        $this->assertTrue($user->profile->isComplete());

        Livewire::actingAs($this->staff('administrator'))->test(ProfileAttributeIndex::class)
            ->call('create')
            ->set('label', 'رنگ مورد علاقه')
            ->set('type', 'select')
            ->set('options', [['value' => null, 'label' => 'آبی'], ['value' => null, 'label' => 'سبز']])
            ->set('is_required', true)
            ->call('save')
            ->assertHasNoErrors();

        $attribute = ProfileAttribute::where('label', 'رنگ مورد علاقه')->firstOrFail();
        $this->assertCount(2, $attribute->options);
        $this->assertFalse($user->profile->fresh()->isComplete());
        $this->assertDatabaseHas('audit_logs', ['action' => 'profile_attribute.created']);
    }

    public function test_attribute_type_cannot_change_once_answered(): void
    {
        $this->completeMember();
        $smoking = ProfileAttribute::where('key', 'smoking')->firstOrFail();

        Livewire::actingAs($this->staff('administrator'))->test(ProfileAttributeIndex::class)
            ->call('edit', $smoking->id)
            ->set('type', 'text')
            ->call('save')
            ->assertHasErrors('type');

        // Relabelling keeps the stable option keys.
        Livewire::actingAs($this->staff('administrator'))->test(ProfileAttributeIndex::class)
            ->call('edit', $smoking->id)
            ->set('options.0.label', 'اصلاً')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(['value' => 'no', 'label' => 'اصلاً'], $smoking->fresh()->options[0]);
    }

    public function test_profile_attribute_admin_requires_permission(): void
    {
        $this->actingAs($this->staff('moderator'))->get('/admin/profile-attributes')->assertForbidden();
        $this->actingAs($this->staff('administrator'))->get('/admin/profile-attributes')->assertOk()->assertSee('استعمال دخانیات');
    }

    public function test_dashboard_shows_the_readiness_checklist(): void
    {
        $this->actingAs($this->member())->get('/dashboard')
            ->assertOk()
            ->assertSee('آماده شدن برای آشنایی')
            ->assertSee('تکمیل پروفایل');
    }
}
