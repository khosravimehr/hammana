<?php

namespace Tests\Feature\Legal;

use App\Modules\Accounts\Models\LegalDocument;
use App\Modules\Accounts\Models\UserConsent;
use App\Modules\Accounts\Services\LegalAdminService;
use App\Modules\Accounts\Services\LegalService;
use App\Modules\Admin\Livewire\LegalDocuments;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class LegalDocumentsTest extends TestCase
{
    private function memberWhoAcceptedCurrent()
    {
        $member = $this->completeMember();
        app(LegalService::class)->recordAcceptance($member, '127.0.0.1', 'test');

        return $member;
    }

    private function publishNewTerms(bool $reconsent, ?string $summary = 'بند بازپرداخت روشن‌تر شد.'): LegalDocument
    {
        $admin = $this->staff('administrator');
        $component = Livewire::actingAs($admin)->test(LegalDocuments::class)->call('startDraft')
            ->set('body', "# قوانین تازه\n\n".Str::repeat('این متن آزمایشی قوانین است. ', 20))
            ->set('requires_reconsent', $reconsent)->set('change_summary', (string) $summary)
            ->call('publish');

        return LegalDocument::where('type', 'terms')->orderByDesc('version')->first();
    }

    public function test_admin_publishes_a_new_version_and_old_ones_stay_frozen(): void
    {
        $before = LegalDocument::current('terms');
        $new = $this->publishNewTerms(false);

        $this->assertSame($before->version + 1, $new->version);
        $this->assertSame($new->id, LegalDocument::current('terms')->id);
        $this->get('/terms')->assertOk()->assertSee('قوانین تازه');
        $this->assertDatabaseHas('audit_logs', ['action' => 'legal.published']);

        $this->expectException(InvalidArgumentException::class);
        app(LegalAdminService::class)->save($before, ['title' => 'x', 'body' => 'y', 'change_summary' => null, 'requires_reconsent' => false], $this->staff('super_admin'));
    }

    public function test_material_change_asks_members_to_accept_again(): void
    {
        $member = $this->memberWhoAcceptedCurrent();
        $this->publishNewTerms(true);

        $this->actingAs($member)->get('/dashboard')->assertRedirect(route('legal.review'));
        $this->actingAs($member)->get('/legal/review')->assertOk()->assertSee('بند بازپرداخت روشن‌تر شد');
        // Leaving stays possible.
        $this->actingAs($member)->get('/account/security')->assertOk();

        $this->actingAs($member)->post('/legal/review', [])->assertSessionHasErrors('accept');
        $this->actingAs($member)->post('/legal/review', ['accept' => '1'])->assertRedirect(route('dashboard'));

        $this->assertTrue(UserConsent::where('user_id', $member->id)->where('legal_document_id', LegalDocument::current('terms')->id)->exists());
        $this->actingAs($member)->get('/dashboard')->assertOk();
        // Staff are not interrupted.
        $this->actingAs($this->staff('moderator'))->get('/admin')->assertOk();
    }

    public function test_minor_change_and_missing_summary(): void
    {
        $member = $this->memberWhoAcceptedCurrent();
        $this->publishNewTerms(false);
        $this->actingAs($member)->get('/dashboard')->assertOk();

        // Re-consent without a summary for members is refused (validation).
        Livewire::actingAs($this->staff('administrator'))->test(LegalDocuments::class)->call('startDraft')
            ->set('body', Str::repeat('متن آزمایشی قوانین. ', 20))->set('requires_reconsent', true)->set('change_summary', '')
            ->call('publish')->assertHasErrors('change_summary');
    }

    public function test_only_legal_managers_edit(): void
    {
        $this->actingAs($this->staff('moderator'))->get('/admin/legal')->assertForbidden();
        $this->actingAs($this->staff('administrator'))->get('/admin/legal')->assertOk()->assertSee('نسخه‌های منتشرشده');
    }
}
