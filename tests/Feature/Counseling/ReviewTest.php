<?php

namespace Tests\Feature\Counseling;

use App\Modules\Admin\Livewire\CounselingCenterReview;
use App\Modules\Admin\Livewire\CounselingCounselorReview;
use App\Modules\Counseling\Enums\ApprovalStatus;
use App\Modules\Counseling\Enums\DocumentStatus;
use App\Modules\Counseling\Livewire\Center\ApplicationForm;
use App\Modules\Counseling\Models\CounselingDocumentType;
use App\Modules\Counseling\Services\CenterApplications;
use App\Modules\Counseling\Services\CounselingDocuments;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use BuildsCounseling;

    public function test_admin_checks_uploads_and_required_fields_before_direct_approval(): void
    {
        Storage::fake(CounselingDocuments::DISK);
        $admin = $this->staff('super_admin');
        $applications = app(CenterApplications::class);
        $center = $applications->createByAdmin(['name' => 'مرکز مشاوره نمونه'], $admin);
        $review = Livewire::actingAs($admin)->test(CounselingCenterReview::class, ['center' => $center]);
        $review->call('ask', 'approve')->call('decide')->assertHasErrors('message')->assertSee('همه مدارک الزامی');
        foreach (CounselingDocumentType::for('center')->where('is_required', true)->get() as $type) {
            $file = app(CounselingDocuments::class)->upload($center, null, $type, $this->pdf(), $admin);
            $review->call('reviewDocument', $file->id, 'accepted')->assertSee('مدرک پذیرفته شد');
        }
        $review->call('ask', 'approve')->call('decide')->assertHasErrors('message')->assertSee('اطلاعات الزامی');
        $this->assertSame(ApprovalStatus::Draft, $center->refresh()->status);
        $applications->update($center, $this->centerData(), $admin);
        $review->call('ask', 'approve')->call('decide')->assertHasNoErrors();
        $this->assertSame(ApprovalStatus::Approved, $center->refresh()->status);
    }

    public function test_counselor_editor_reports_success_only_after_storing_a_valid_credential(): void
    {
        $disk = Storage::fake(CounselingDocuments::DISK);
        $center = $this->approvedCenter();
        $person = $this->bookableCounselor($center);
        $type = CounselingDocumentType::for('counselor')->firstOrFail();
        $url = route('counseling.document.upload', [$center, $type, $person], false);
        $editor = Livewire::actingAs($this->ownerOf($center))
            ->test(\App\Modules\Counseling\Livewire\Center\CounselorEditor::class, ['counselor' => $person->id])
            ->call('goTo', 3);
        $editor->assertSee($url, false);
        $this->postJson($url, ['document' => \Illuminate\Http\UploadedFile::fake()->createWithContent('invalid.pdf', 'invalid')])
            ->assertUnprocessable();
        $this->assertSame(0, $person->documents()->count());
        $this->postJson($url, ['document' => $this->pdf('credential.pdf')])
            ->assertCreated()->assertExactJson(['saved' => true]);
        $editor->call('$refresh')->assertSee('credential.pdf');
        $this->actingAs($this->ownerOf($this->approvedCenter()))->postJson($url, ['document' => $this->pdf()])->assertNotFound();
        $document = $person->documents()->sole();
        $disk->assertExists($document->path);
        $this->assertSame(DocumentStatus::Pending, $document->status);
    }

    public function test_upload_rejection_correction_and_scoped_review(): void
    {
        Storage::fake(CounselingDocuments::DISK);
        $center = $this->approvedCenter();
        $other = $this->approvedCenter();
        $type = CounselingDocumentType::for('center')->firstOrFail();
        $upload = route('counseling.document.upload', [$center, $type], false);
        $owner = $this->ownerOf($center);
        Livewire::actingAs($owner)->test(ApplicationForm::class)->call('goTo', 4)
            ->assertSee($upload, false);
        $this->postJson($upload, ['document' => $this->pdf()])->assertCreated();
        $file = $center->documents()->sole();
        $admin = $this->staff('super_admin');
        try {
            Livewire::actingAs($admin)->test(CounselingCenterReview::class, ['center' => $other])
                ->call('reviewDocument', $file->id, 'accepted');
            $this->fail('A different application must not resolve this document.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertSame(DocumentStatus::Pending, $file->refresh()->status);
        }
        Livewire::test(CounselingCenterReview::class, ['center' => $center])
            ->call('startRejectDocument', $file->id)->call('rejectDocument')->assertHasErrors('docNote')
            ->set('docNote', 'تصویر واضح نیست')->call('rejectDocument')->assertHasNoErrors();
        $this->assertSame(DocumentStatus::Rejected, $file->refresh()->status);
        Livewire::actingAs($owner)->test(ApplicationForm::class)->call('goTo', 4)
            ->assertSee('تصویر واضح نیست');
        $this->postJson($upload, ['document' => $this->pdf()])->assertCreated();
        $this->assertSame(DocumentStatus::Pending, $center->documents()->sole()->status);
    }

    public function test_two_reviewers_opening_the_same_submission_record_one_transition(): void
    {
        $center = $this->approvedCenter();
        $center->forceFill(['status' => ApprovalStatus::Submitted])->save();
        $stale = $center->fresh();
        $first = $this->staff('super_admin');
        $second = $this->staff('super_admin');
        Livewire::actingAs($first)->test(CounselingCenterReview::class, ['center' => $center])->assertOk();
        Livewire::actingAs($second)->test(CounselingCenterReview::class, ['center' => $stale])->assertOk();
        $this->assertSame(ApprovalStatus::UnderReview, $center->refresh()->status);
        $event = $center->events()->where('to_status', ApprovalStatus::UnderReview->value)->sole();
        $this->assertSame($first->id, $event->actor_id);
    }

    public function test_viewer_cannot_review_center_or_counselor_documents(): void
    {
        Storage::fake(CounselingDocuments::DISK);
        $viewer = $this->staff('support_operator');
        $viewer->givePermissionTo('counseling.view');
        $center = $this->approvedCenter();
        $person = $this->bookableCounselor($center);
        foreach (['center' => CounselingCenterReview::class, 'counselor' => CounselingCounselorReview::class] as $kind => $page) {
            $subject = $kind === 'center' ? null : $person;
            $file = app(CounselingDocuments::class)->upload($center, $subject, CounselingDocumentType::for($kind)->firstOrFail(), $this->pdf(), $this->ownerOf($center));
            Livewire::actingAs($viewer)->test($page, [$kind => $subject ?? $center])
                ->assertDontSee('reviewDocument(', false)->call('reviewDocument', $file->id, 'accepted')->assertForbidden();
            $this->assertSame(DocumentStatus::Pending, $file->refresh()->status);
        }
    }
}
