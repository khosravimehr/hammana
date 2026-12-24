<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Accounts\Rules\IranianMobile;
use App\Modules\Accounts\Rules\PersianName;
use App\Modules\Admin\Livewire\Concerns\ReviewsCounselingApplication;
use App\Modules\Counseling\Enums\ApprovalStatus;
use App\Modules\Counseling\Enums\CenterRole;
use App\Modules\Counseling\Models\CenterUser;
use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\CounselingDocument;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Services\ApprovalWorkflow;
use App\Modules\Counseling\Services\CenterApplications;
use App\Modules\Counseling\Services\CounselingDocuments;
use App\Modules\Counseling\Support\CounselingCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One center application for hammana staff: details, documents (accept / reject each),
 * decisions with history, the center's sign-in accounts and its counselors.
 */
#[Layout('components.layouts.admin')]
class CounselingCenterReview extends Component
{
    use ReviewsCounselingApplication;

    #[Locked]
    public int $centerId;

    public array $user = ['first_name' => '', 'last_name' => '', 'mobile' => '', 'role' => 'owner'];

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('counseling.view') || auth()->user()?->can('counseling.manage'), 403);
    }

    public function mount(CounselingCenter $center): void
    {
        $this->centerId = $center->id;
        // Opening a freshly submitted application starts the review (the applicant sees "under review").
        if ($center->status === ApprovalStatus::Submitted && Auth::user()->can('counseling.review')) {
            app(ApprovalWorkflow::class)->apply($center, 'review', Auth::user());
        }
    }

    private function center(): CounselingCenter
    {
        return CounselingCenter::with(['city.province', 'approver'])->findOrFail($this->centerId);
    }

    protected function documentQuery(): Builder
    {
        return CounselingDocument::where('counseling_center_id', $this->centerId)->whereNull('counselor_id');
    }

    protected function subjectStatus(): ApprovalStatus
    {
        return $this->center()->status;
    }

    protected function appliesTo(): string
    {
        return 'center';
    }

    protected function applyDecision(string $action, ?string $message, ?string $internal): void
    {
        app(CenterApplications::class)->decide($this->center(), $action, Auth::user(), $message, $internal);
    }

    public function addUser(CenterApplications $applications): void
    {
        abort_unless(Auth::user()->can('counseling.manage'), 403);
        $this->validate([
            'user.first_name' => ['required', 'string', 'max:60', new PersianName],
            'user.last_name' => ['required', 'string', 'max:80', new PersianName],
            'user.mobile' => ['required', new IranianMobile],
            'user.role' => ['required', Rule::enum(CenterRole::class)],
        ], [], ['user.first_name' => 'نام', 'user.last_name' => 'نام خانوادگی', 'user.mobile' => 'موبایل', 'user.role' => 'نقش']);
        try {
            $applications->addUser($this->center(), $this->user['mobile'], $this->user['first_name'], $this->user['last_name'], CenterRole::from($this->user['role']), Auth::user());
        } catch (InvalidArgumentException $e) {
            $this->addError('user.mobile', $e->getMessage() === 'taken' ? 'این شماره به حساب دیگری در هم‌مانا (عضو، کارمند یا مرکز دیگر) تعلق دارد.' : 'شماره موبایل معتبر نیست.');

            return;
        }
        $this->user = ['first_name' => '', 'last_name' => '', 'mobile' => '', 'role' => 'manager'];
        $this->notice = 'کاربر به مرکز افزوده شد و پیامک تعیین رمز برایش ارسال شد.';
    }

    public function removeUser(int $id, CenterApplications $applications): void
    {
        abort_unless(Auth::user()->can('counseling.manage'), 403);
        try {
            $applications->removeUser(CenterUser::where('counseling_center_id', $this->centerId)->findOrFail($id), Auth::user());
            $this->notice = 'دسترسی کاربر به مرکز برداشته شد.';
        } catch (InvalidArgumentException) {
            $this->notice = 'این کاربر را نمی‌توان حذف کرد.';
        }
    }

    public function render(CenterApplications $applications, CounselingDocuments $documents)
    {
        $center = $this->center();

        return view('admin.counseling-center', [
            'center' => $center,
            'documentRows' => $this->reviewDocumentRows(),
            'completeness' => $documents->completeness($center, null, true),
            'missing' => $applications->missing($center),
            'decisions' => $this->availableDecisions(),
            'events' => $center->events()->with('actor')->get(),
            'members' => CenterUser::with('user')->where('counseling_center_id', $center->id)->orderBy('role')->get(),
            'counselors' => Counselor::where('counseling_center_id', $center->id)->orderBy('last_name')->get(),
            'types' => CounselingCatalog::CENTER_TYPES,
            'specialties' => CounselingCatalog::SPECIALTIES,
            'roles' => collect(CenterRole::cases())->mapWithKeys(fn ($r) => [$r->value => $r->label()])->all(),
            'canManage' => Auth::user()->can('counseling.manage'),
        ])->title('بررسی مرکز: '.$center->name);
    }
}
