<?php

namespace App\Modules\Admin\Livewire;

use App\Models\User;
use App\Support\Iran\Digits;
use App\Support\Iran\Mobile;
use App\Modules\Counseling\Enums\AppointmentStatus;
use App\Modules\Counseling\Enums\ApprovalStatus;
use App\Modules\Counseling\Enums\CaseTopic;
use App\Modules\Counseling\Enums\ConsultationMethod;
use App\Modules\Counseling\Models\CounselingAppointment;
use App\Modules\Counseling\Models\CounselingCase;
use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\CounselingDocumentType;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Services\AppointmentService;
use App\Modules\Counseling\Services\CenterApplications;
use App\Modules\Counseling\Services\CounselingService;
use App\Support\Audit\AuditLogger;
use App\Support\Iran\Jalali;
use App\Support\Livewire\WithZaryabPagination;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Counseling administration: the center and counselor review queues, all appointments,
 * the required-documents configuration and member referrals. Staff with counseling.view
 * may look; creating, configuring and cancelling need counseling.manage, decisions (on the
 * review pages) counseling.review. Counselor case notes are never shown here.
 */
#[Layout('components.layouts.admin')]
#[Title('مراکز مشاوره')]
class CounselingAdmin extends Component
{
    use WithZaryabPagination;

    #[Url(except: 'centers')]
    public string $tab = 'centers';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $q = '';

    // Appointment filters
    #[Url(except: '')]
    public string $center = '';

    #[Url(except: '')]
    public string $method = '';

    #[Url(except: '')]
    public string $date = '';

    public bool $showCreate = false;

    public string $newCenterName = '';

    public bool $showType = false;

    #[Locked]
    public ?int $typeId = null;

    public array $type = [];

    public bool $showCancel = false;

    #[Locked]
    public ?int $cancelId = null;

    public string $cancelReason = '';

    public bool $showRefer = false;

    public array $refer = [];

    #[Locked]
    public ?string $notice = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('counseling.view') || auth()->user()?->can('counseling.manage'), 403);
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['tab', 'status', 'q', 'center', 'method', 'date'], true)) {
            $this->resetPage();
        }
        if ($name === 'tab') {
            $this->status = '';
            $this->q = '';
        }
    }

    private function requireManage(): void
    {
        abort_unless(Auth::user()->can('counseling.manage'), 403);
    }

    // ── Centers ───────────────────────────────────────────────────────────

    public function openCreate(): void
    {
        $this->requireManage();
        $this->newCenterName = '';
        $this->resetValidation();
        $this->showCreate = true;
    }

    /** Creates a draft center and opens the full registration form for the admin. */
    public function createCenter(CenterApplications $applications): void
    {
        $this->requireManage();
        $this->validate(['newCenterName' => ['required', 'string', 'min:3', 'max:150']], [], ['newCenterName' => 'نام مرکز']);
        $center = $applications->createByAdmin(['name' => $this->newCenterName], Auth::user());
        $this->redirect(route('admin.counseling.center.edit', $center));
    }

    // ── Required documents configuration ─────────────────────────────────

    public function editType(?int $id = null, string $appliesTo = 'center'): void
    {
        $this->requireManage();
        $t = $id ? CounselingDocumentType::findOrFail($id) : null;
        $this->typeId = $t?->id;
        $this->type = [
            'applies_to' => $t->applies_to ?? (in_array($appliesTo, ['center', 'counselor'], true) ? $appliesTo : 'center'),
            'title' => $t->title ?? '', 'description' => $t->description ?? '',
            'is_required' => $t->is_required ?? true, 'is_active' => $t->is_active ?? true, 'sort_order' => (string) ($t->sort_order ?? 0),
        ];
        $this->resetValidation();
        $this->showType = true;
    }

    public function saveType(AuditLogger $audit): void
    {
        $this->requireManage();
        $data = $this->validate([
            'type.applies_to' => ['required', Rule::in(['center', 'counselor'])],
            'type.title' => ['required', 'string', 'min:3', 'max:150'],
            'type.description' => ['nullable', 'string', 'max:500'],
            'type.is_required' => ['boolean'],
            'type.is_active' => ['boolean'],
            'type.sort_order' => ['required', 'integer', 'min:0', 'max:999'],
        ], [], ['type.title' => 'عنوان مدرک', 'type.sort_order' => 'ترتیب'])['type'];
        $data['description'] = $data['description'] ?: null;

        if ($this->typeId) {
            $type = CounselingDocumentType::findOrFail($this->typeId);
            $type->update($data);
        } else {
            $type = CounselingDocumentType::create($data);
        }
        $audit->log($this->typeId ? 'counseling.document_type_updated' : 'counseling.document_type_created', $type, ['title' => $type->title], Auth::user());
        $this->showType = false;
        $this->notice = 'نوع مدرک ذخیره شد.';
    }

    // ── Appointments ─────────────────────────────────────────────────────

    public function askCancel(int $id): void
    {
        $this->requireManage();
        CounselingAppointment::findOrFail($id);
        $this->cancelId = $id;
        $this->cancelReason = '';
        $this->resetValidation();
        $this->showCancel = true;
    }

    /** Exceptional cancellation by hammana support (e.g. a center that cannot be reached). */
    public function cancelAppointment(AppointmentService $appointments): void
    {
        $this->requireManage();
        $this->validate(['cancelReason' => ['required', 'string', 'min:3', 'max:500']], [], ['cancelReason' => 'دلیل']);
        try {
            $appointments->cancelByCenter(CounselingAppointment::with(['counselor', 'member'])->findOrFail((int) $this->cancelId), Auth::user(), 'لغو توسط پشتیبانی هم‌مانا: '.$this->cancelReason);
            $this->notice = 'نوبت لغو شد و به عضو و مرکز اطلاع داده شد.';
        } catch (InvalidArgumentException) {
            $this->notice = 'این نوبت در وضعیت فعلی قابل لغو نیست.';
        }
        $this->showCancel = false;
    }

    // ── Referrals ────────────────────────────────────────────────────────

    public function newReferral(): void
    {
        $this->requireManage();
        $this->refer = ['member' => '', 'center_id' => (string) (CounselingCenter::operational()->value('id') ?? ''), 'topic' => 'pre_marriage', 'note' => ''];
        $this->resetValidation();
        $this->showRefer = true;
    }

    public function saveReferral(CounselingService $counseling): void
    {
        $this->requireManage();
        $this->validate([
            'refer.member' => ['required', 'string'],
            'refer.center_id' => ['required', Rule::exists('counseling_centers', 'id')->where('status', ApprovalStatus::Approved->value)],
            'refer.topic' => ['required', Rule::enum(CaseTopic::class)],
            'refer.note' => ['nullable', 'string', 'max:1000'],
        ], [], ['refer.member' => 'عضو', 'refer.center_id' => 'مرکز']);

        $term = trim(Digits::toLatin($this->refer['member']));
        $mobile = Mobile::normalize($term);
        $member = User::role('member')->where($mobile !== null
            ? ['mobile' => $mobile]
            : ['id' => ctype_digit($term) ? (int) $term : 0])->first();
        if ($member === null) {
            $this->addError('refer.member', 'عضوی با این شناسه یا شماره موبایل پیدا نشد.');

            return;
        }

        $counseling->refer(Auth::user(), $member, CounselingCenter::findOrFail($this->refer['center_id']), CaseTopic::from($this->refer['topic']), $this->refer['note'] ?: null);
        $this->showRefer = false;
        $this->notice = 'ارجاع ثبت شد. پس از رضایت عضو، پرونده برای مرکز قابل مشاهده می‌شود.';
    }

    public function render()
    {
        $statusCounts = fn (string $model) => $model::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all();
        $term = trim($this->q);
        $status = ApprovalStatus::tryFrom($this->status);

        return view('admin.counseling', [
            'centers' => $this->tab === 'centers' ? CounselingCenter::with('city')->withCount('counselors')
                ->when($status, fn ($q) => $q->where('status', $status->value))
                ->when($this->status === 'pending', fn ($q) => $q->whereIn('status', [ApprovalStatus::Submitted->value, ApprovalStatus::UnderReview->value]))
                ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('license_no', $term)))
                ->orderByRaw("case when status in ('submitted','under_review') then 0 else 1 end")->latest('updated_at')->paginate(20) : null,
            'counselors' => $this->tab === 'counselors' ? Counselor::with('center')
                ->when($status, fn ($q) => $q->where('status', $status->value))
                ->when($this->status === 'pending', fn ($q) => $q->whereIn('status', [ApprovalStatus::Submitted->value, ApprovalStatus::UnderReview->value]))
                ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('last_name', 'like', "%{$term}%")->orWhere('first_name', 'like', "%{$term}%")->orWhere('license_no', $term)))
                ->orderByRaw("case when status in ('submitted','under_review') then 0 else 1 end")->latest('updated_at')->paginate(20) : null,
            'appointments' => $this->tab === 'appointments' ? $this->appointmentQuery()->paginate(20) : null,
            'types' => $this->tab === 'documents' ? CounselingDocumentType::orderBy('applies_to')->orderBy('sort_order')->orderBy('id')->get()->groupBy('applies_to') : collect(),
            'cases' => $this->tab === 'cases' ? CounselingCase::with(['member', 'center', 'counselor', 'activeConsent'])->latest('id')->paginate(25) : null,
            'centerCounts' => $statusCounts(CounselingCenter::class),
            'counselorCounts' => $statusCounts(Counselor::class),
            'statuses' => ApprovalStatus::cases(),
            'appointmentStatuses' => AppointmentStatus::cases(),
            'methods' => ConsultationMethod::cases(),
            'centerOptions' => CounselingCenter::whereIn('status', [ApprovalStatus::Approved->value, ApprovalStatus::Suspended->value])->orderBy('name')->pluck('name', 'id')->all(),
            'topics' => CaseTopic::cases(),
            'canManage' => Auth::user()->can('counseling.manage'),
        ]);
    }

    private function appointmentQuery()
    {
        $day = $this->date !== '' ? Jalali::parseDate($this->date) : null;

        return CounselingAppointment::with(['center', 'counselor', 'member'])
            ->when($this->center !== '', fn ($q) => $q->where('counseling_center_id', (int) $this->center))
            ->when(ConsultationMethod::tryFrom($this->method), fn ($q, $m) => $q->where('method', $m->value))
            ->when(AppointmentStatus::tryFrom($this->status), fn ($q, $s) => $q->where('status', $s->value))
            ->when($day, fn ($q) => $q->whereBetween('starts_at', [$day->startOfDay(), $day->endOfDay()]))
            ->latest('starts_at');
    }
}
