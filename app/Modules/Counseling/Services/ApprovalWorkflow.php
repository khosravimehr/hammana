<?php

namespace App\Modules\Counseling\Services;

use App\Models\User;
use App\Modules\Counseling\Enums\ApprovalStatus as S;
use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\CounselingStatusEvent;
use App\Modules\Counseling\Models\Counselor;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The application lifecycle shared by centers and counselors (docs/COUNSELING-DESIGN.md §3).
 * Center users may only submit; every decision needs the admin permission counseling.review.
 * Each change is written to counseling_status_events (history) and the audit log.
 */
class ApprovalWorkflow
{
    /** action => [allowed from-states, to-state] */
    private const ACTIONS = [
        'submit' => [[S::Draft, S::NeedsInfo, S::Rejected], S::Submitted],
        'review' => [[S::Submitted], S::UnderReview],
        'approve' => [[S::Draft, S::Submitted, S::UnderReview, S::NeedsInfo], S::Approved],
        'request_info' => [[S::Submitted, S::UnderReview], S::NeedsInfo],
        'reject' => [[S::Submitted, S::UnderReview, S::NeedsInfo], S::Rejected],
        'suspend' => [[S::Approved], S::Suspended],
        'reactivate' => [[S::Suspended], S::Approved],
    ];

    public function __construct(private readonly AuditLogger $audit, private readonly CounselingDocuments $documents) {}

    public static function can(string $action, S $from): bool
    {
        return in_array($from, self::ACTIONS[$action][0] ?? [], true);
    }

    /**
     * @throws AuthorizationException when an admin action is attempted without counseling.review
     * @throws InvalidArgumentException('state') when the action is not allowed from the current status
     */
    public function apply(CounselingCenter|Counselor $subject, string $action, User $actor, ?string $message = null, ?string $internal = null): void
    {
        if ($action !== 'submit' && ! $actor->can('counseling.review')) {
            throw new AuthorizationException;
        }
        if (in_array($action, ['request_info', 'reject', 'suspend'], true) && blank($message)) {
            throw new InvalidArgumentException('message');
        }

        DB::transaction(function () use ($subject, $action, $actor, $message, $internal) {
            $subject = $subject->newQuery()->lockForUpdate()->findOrFail($subject->getKey());
            [$from, $to] = self::ACTIONS[$action];
            // A second reviewer may have opened a stale submitted application.
            if ($action === 'review' && $subject->status !== S::Submitted) {
                return;
            }
            if (! in_array($subject->status, $from, true)) {
                throw new InvalidArgumentException('state');
            }
            if ($action === 'approve' && setting('counseling.approval_requires_documents')) {
                $counselor = $subject instanceof Counselor ? $subject : null;
                if (! $this->documents->completeness($counselor?->center ?? $subject, $counselor, true)['done']) {
                    throw new InvalidArgumentException('documents');
                }
            }
            if ($action === 'approve') {
                $missing = $subject instanceof Counselor
                    ? CounselorRegistry::missingFields($subject)
                    : CenterApplications::missingFields($subject);
                if ($missing !== []) {
                    throw new InvalidArgumentException('incomplete');
                }
            }
            $old = $subject->status;

            $subject->forceFill(['status' => $to]);
            match ($action) {
                'submit' => $subject->forceFill(['submitted_at' => now()]),
                'approve' => $subject->forceFill(['approved_at' => now(), 'approved_by' => $actor->id, 'review_message' => $message ? trim($message) : null]),
                'request_info', 'reject', 'suspend' => $subject->forceFill(['review_message' => trim((string) $message)]),
                'reactivate' => $subject->forceFill(['review_message' => $message ? trim($message) : null]),
                default => null,
            };
            $subject->save();

            $type = $subject instanceof Counselor ? 'counselor' : 'center';
            $this->record($type, $subject->id, $subject instanceof Counselor ? $subject->counseling_center_id : $subject->id, $old->value, $to->value, $actor, $message, $internal);
            $this->audit->log("counseling.{$type}_{$action}", $subject, ['from' => $old->value, 'to' => $to->value], $actor);
        });
    }

    public function record(string $type, int $id, int $centerId, ?string $from, string $to, ?User $actor, ?string $message = null, ?string $internal = null): void
    {
        CounselingStatusEvent::forceCreate([
            'subject_type' => $type, 'subject_id' => $id, 'counseling_center_id' => $centerId,
            'from_status' => $from, 'to_status' => $to, 'actor_id' => $actor?->id,
            'message' => filled($message) ? mb_substr(trim($message), 0, 1000) : null,
            'internal_note' => filled($internal) ? mb_substr(trim($internal), 0, 1000) : null,
        ]);
    }
}
