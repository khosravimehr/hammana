<?php

namespace Tests\Feature\Admin;

use App\Modules\Admin\Livewire\MatchingRuleIndex;
use App\Modules\Matching\Models\MatchingRule;
use Livewire\Livewire;
use Tests\TestCase;

class MatchingAdminTest extends TestCase
{
    public function test_admin_creates_a_rule_from_known_sources_only(): void
    {
        Livewire::actingAs($this->staff('administrator'))->test(MatchingRuleIndex::class)
            ->call('create')
            ->set('form.name', 'نزدیکی قد')
            ->set('form.comparison', 'near')
            ->set('form.left_source', 'profile:height_cm')
            ->set('form.right_source', 'question:does_not_exist')
            ->set('form.explanation', 'قد شما نزدیک به هم است.')
            ->call('save')
            ->assertHasErrors(['form.right_source', 'form.tolerance'])
            ->set('form.right_source', 'profile:height_cm')
            ->set('form.tolerance', '10')
            ->call('save')
            ->assertHasNoErrors();

        $rule = MatchingRule::where('name', 'نزدیکی قد')->firstOrFail();
        $this->assertSame(10, $rule->tolerance);
        $this->assertDatabaseHas('audit_logs', ['action' => 'matching_rule.created', 'subject_id' => $rule->id]);
    }

    public function test_matching_admin_requires_permission(): void
    {
        $this->actingAs($this->staff('support_operator'))->get('/admin/matching-rules')->assertForbidden();
        $this->actingAs($this->staff('administrator'))->get('/admin/matching-rules')->assertOk()->assertSee('سن در بازه مطلوب');
    }
}
