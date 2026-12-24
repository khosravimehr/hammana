<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Admin\Livewire\Concerns\ReviewsCounselingApplication;
use App\Modules\Counseling\Enums\ApprovalStatus;
use App\Modules\Counseling\Models\CounselingAppointment;
use App\Modules\Counseling\Models\CounselingDocument;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Models\CounselorAvailability;
use App\Modules\Counseling\Services\ApprovalWorkflow;
use App\Modules\Counseling\Services\CounselingDocuments;
use App\Modules\Counseling\Services\CounselorRegistry;
use App\Modules\Counseling\Support\CounselingCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One counselor application, reviewed independently of the center's own approval. */
#[Layout('components.layouts.admin')]
class CounselingCounselorReview extends Component
{
    use ReviewsCounselingApplication;

    #[Locked]
    public int $counselorId;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('counseling.view') || auth()->user()?->can('counseling.manage'), 403);
    }

    public function mount(Counselor $counselor): void
    {
        $this->counselorId = $counselor->id;
        if ($counselor->status === ApprovalStatus::Submitted && Auth::user()->can('counseling.review')) {
            app(ApprovalWorkflow::class)->apply($counselor, 'review', Auth::user());
        }
    }

    private function counselor(): Counselor
    {
        return Counselor::with(['center.city', 'methods', 'availabilities', 'user', 'approver'])->findOrFail($this->counselorId);
    }

    protected function documentQuery(): Builder
    {
        return CounselingDocument::where('counselor_id', $this->counselorId);
    }

    protected function subjectStatus(): ApprovalStatus
    {
        return $this->counselor()->status;
    }

    protected function appliesTo(): string
    {
        return 'counselor';
    }

    protected function applyDecision(string $action, ?string $message, ?string $internal): void
    {
        app(CounselorRegistry::class)->decide($this->counselor(), $action, Auth::user(), $message, $internal);
    }

    public function render(CounselorRegistry $registry, CounselingDocuments $documents)
    {
        $counselor = $this->counselor();

        return view('admin.counseling-counselor', [
            'counselor' => $counselor,
            'documentRows' => $this->reviewDocumentRows(),
            'completeness' => $documents->completeness($counselor->center, $counselor, true),
            'missing' => $registry->missing($counselor),
            'decisions' => $this->availableDecisions(),
            'events' => $counselor->events()->with('actor')->get(),
            'degrees' => CounselingCatalog::DEGREES,
            'specialties' => CounselingCatalog::SPECIALTIES,
            'languages' => CounselingCatalog::LANGUAGES,
            'weekdays' => CounselorAvailability::WEEKDAYS,
            'upcoming' => CounselingAppointment::where('counselor_id', $counselor->id)->whereIn('status', ['pending', 'confirmed'])->where('starts_at', '>=', now())->count(),
            'canManage' => Auth::user()->can('counseling.manage'),
        ])->title('بررسی مشاور: '.$counselor->fullName());
    }
}
