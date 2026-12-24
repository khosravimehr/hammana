<?php

namespace Tests\Feature\Counseling;

use App\Modules\Accounts\Livewire\Register;
use App\Modules\Counseling\Enums\ApprovalStatus;
use App\Modules\Counseling\Enums\DocumentStatus;
use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\CounselingDocumentType;
use App\Modules\Counseling\Services\CenterApplications;
use App\Modules\Counseling\Services\CounselingDocuments;
use App\Modules\Counseling\Services\CounselorRegistry;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ApplicationsTest extends TestCase
{
    use BuildsCounseling;

    public function test_center_can_prepare_private_credentials_during_review(): void
    {
        Storage::fake(CounselingDocuments::DISK);
        $this->get(route('center.register'))->assertOk()->assertSee('dir="rtl"', false);
        $wizard = Livewire::test(Register::class, ['kind' => 'center'])
            ->set('mobile', '09121234567')->set('acceptTerms', true)->call('sendCode');
        $wizard->set('code', $this->lastCodeFor('09121234567'))->call('verifyCode')
            ->set('first_name', 'مریم')->set('last_name', 'احمدی')
            ->set('password', 'secret123')->set('password_confirmation', 'secret123')
            ->set('center_name', 'مرکز آرامش')->call('complete')->assertHasNoErrors()
            ->assertRedirect(route('center.dashboard'));

        $center = CounselingCenter::sole();
        $owner = $this->ownerOf($center);
        $admin = $this->staff('super_admin');
        $this->assertSame(ApprovalStatus::Draft, $center->status);
        $applications = app(CenterApplications::class);
        $applications->update($center, $this->centerData(), $owner);
        $files = app(CounselingDocuments::class);
        foreach (CounselingDocumentType::for('center')->get() as $type) {
            $file = $files->upload($center, null, $type, $this->pdf(), $owner);
            $files->review($file, DocumentStatus::Accepted, null, $admin);
        }
        $applications->submit($center, $owner);
        $applications->decide($center, 'request_info', $admin, 'اصلاح نشانی', 'یادداشت داخلی');
        $this->actingAs($owner)->get(route('center.application'))->assertOk()
            ->assertSee('اصلاح نشانی')->assertDontSee('یادداشت داخلی');
        $applications->update($center, ['address' => 'تهران، میدان ولیعصر، پلاک ۲۰'], $owner);
        $applications->submit($center, $owner);
        $this->get(route('center.dashboard'))->assertOk()->assertSee('آماده‌سازی پرونده مشاوران');
        $this->actingAs($owner)->get(route('center.counselors'))->assertOk()->assertSee('ثبت مشاور تازه');
        $this->get(route('center.counselors.create'))->assertOk();
        $registry = app(CounselorRegistry::class);
        $person = $registry->create($center->refresh(), $this->counselorData(), $owner);
        $this->assertFalse($person->isBookable());
        $types = CounselingDocumentType::for('counselor')->get();
        $this->assertNotEmpty($types);
        foreach ($types as $type) {
            $file = $files->upload($center, $person, $type, $this->pdf(), $owner);
            $this->get(route('counseling.document', $file))->assertOk();
            $files->review($file, DocumentStatus::Accepted, null, $admin);
        }
        $other = $this->ownerOf($this->approvedCenter());
        $this->actingAs($other)->get(route('counseling.document', $file))->assertNotFound();
        $this->get(route('center.counselors.edit', $person))->assertNotFound();
        $applications->decide($center, 'approve', $admin);
        $this->assertSame(ApprovalStatus::Draft, $person->refresh()->status);
        $registry->submit($person, $owner);
        $registry->decide($person, 'approve', $admin);
        $this->assertSame(ApprovalStatus::Approved, $person->refresh()->status);
        $this->assertTrue($person->events()->where('actor_id', $admin->id)->where('to_status', 'approved')->exists());
    }
}
