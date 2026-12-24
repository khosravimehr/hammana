<?php

namespace App\Modules\Admin\Livewire\Concerns;

use App\Modules\Counseling\Enums\DocumentStatus;
use App\Modules\Counseling\Models\CounselingDocumentType;
use App\Modules\Counseling\Services\ApprovalWorkflow;
use App\Modules\Counseling\Services\CounselingDocuments;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Locked;

/**
 * Admin review of a center or counselor application: per-document accept / reject and the
 * status decision (review, approve, request info, reject, suspend, reactivate) with a message
 * for the applicant and an optional internal note. Decisions need counseling.review.
 */
trait ReviewsCounselingApplication
{
    public bool $showDecision = false;

    #[Locked]
    public string $decision = '';

    public string $message = '';

    public string $internal = '';

    public bool $showDocReject = false;

    #[Locked]
    public ?int $docId = null;

    public string $docNote = '';

    public ?string $notice = null;

    public const DECISIONS = [
        'review' => 'شروع بررسی',
        'approve' => 'تأیید',
        'request_info' => 'درخواست اطلاعات تکمیلی',
        'reject' => 'رد درخواست',
        'suspend' => 'تعلیق',
        'reactivate' => 'رفع تعلیق',
    ];

    /** The application's own documents (scoped query). */
    abstract protected function documentQuery(): Builder;

    abstract protected function applyDecision(string $action, ?string $message, ?string $internal): void;

    abstract protected function subjectStatus(): \App\Modules\Counseling\Enums\ApprovalStatus;

    abstract protected function appliesTo(): string;   // center | counselor

    protected function requireReview(): void
    {
        abort_unless(Auth::user()->can('counseling.review'), 403);
    }

    public function reviewDocument(int $id, string $status): void
    {
        $this->requireReview();
        if ($status !== 'accepted') {
            $this->startRejectDocument($id);

            return;
        }
        $document = $this->documentQuery()->findOrFail($id);
        app(CounselingDocuments::class)->review($document, DocumentStatus::Accepted, null, Auth::user());
        $this->notice = 'مدرک پذیرفته شد.';
    }

    public function startRejectDocument(int $id): void
    {
        $this->requireReview();
        $this->documentQuery()->findOrFail($id);
        $this->docId = $id;
        $this->docNote = '';
        $this->resetValidation();
        $this->showDocReject = true;
    }

    public function rejectDocument(): void
    {
        $this->requireReview();
        $this->validate(['docNote' => ['required', 'string', 'min:3', 'max:500']], [], ['docNote' => 'دلیل']);
        $document = $this->documentQuery()->findOrFail((int) $this->docId);
        app(CounselingDocuments::class)->review($document, DocumentStatus::Rejected, $this->docNote, Auth::user());
        $this->showDocReject = false;
        $this->notice = 'مدرک رد شد. دلیل برای متقاضی نمایش داده می‌شود.';
    }

    public function ask(string $action): void
    {
        $this->requireReview();
        abort_unless(array_key_exists($action, self::DECISIONS), 404);
        $this->decision = $action;
        $this->message = '';
        $this->internal = '';
        $this->resetValidation();
        $this->showDecision = true;
    }

    public function decide(): void
    {
        $this->requireReview();
        $needsMessage = in_array($this->decision, ['request_info', 'reject', 'suspend'], true);
        $this->validate([
            'message' => [$needsMessage ? 'required' : 'nullable', 'string', 'max:1000'],
            'internal' => ['nullable', 'string', 'max:1000'],
        ], [], ['message' => 'پیام برای متقاضی', 'internal' => 'یادداشت داخلی']);

        try {
            $this->applyDecision($this->decision, filled($this->message) ? trim($this->message) : null, filled($this->internal) ? trim($this->internal) : null);
        } catch (InvalidArgumentException $e) {
            $this->addError('message', match ($e->getMessage()) {
                'incomplete' => 'پیش از تأیید، اطلاعات الزامی پرونده را کامل کنید.',
                'documents' => 'پیش از تأیید، همه مدارک الزامی باید پذیرفته شوند.',
                'message' => 'پیام برای متقاضی را بنویسید.',
                'center' => 'مرکز این مشاور هنوز تأیید نشده است.',
                default => 'این تصمیم در وضعیت فعلی درخواست ممکن نیست.',
            });

            return;
        } catch (AuthorizationException) {
            abort(403);
        }
        $this->showDecision = false;
        $this->notice = 'تصمیم «'.self::DECISIONS[$this->decision].'» ثبت شد و به متقاضی اطلاع داده شد.';
    }

    /** Decisions allowed from the current status. */
    protected function availableDecisions(): array
    {
        if (! Auth::user()->can('counseling.review')) {
            return [];
        }

        return array_filter(self::DECISIONS, fn ($label, $action) => ApprovalWorkflow::can($action, $this->subjectStatus()), ARRAY_FILTER_USE_BOTH);
    }

    /** Document types with this application's uploads (inactive types still show their uploads). */
    protected function reviewDocumentRows(): array
    {
        $docs = $this->documentQuery()->latest('id')->get()->groupBy('document_type_id');

        return CounselingDocumentType::where('applies_to', $this->appliesTo())
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $docs->keys()))
            ->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn ($type) => ['type' => $type, 'documents' => $docs[$type->id] ?? collect()])->all();
    }
}
