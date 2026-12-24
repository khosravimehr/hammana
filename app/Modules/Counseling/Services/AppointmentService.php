<?php

namespace App\Modules\Counseling\Services;

use App\Models\User;
use App\Modules\Counseling\Enums\AppointmentStatus as A;
use App\Modules\Counseling\Enums\CaseStatus;
use App\Modules\Counseling\Enums\CaseTopic;
use App\Modules\Counseling\Enums\ConsultationMethod;
use App\Modules\Counseling\Meetings\MeetingProviders;
use App\Modules\Counseling\Models\CounselingAppointment;
use App\Modules\Counseling\Models\CounselingCase;
use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\CounselingConsent;
use App\Modules\Counseling\Models\Counselor;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Consultation appointments (docs/COUNSELING-DESIGN.md §3). A slot shown to the member is
 * revalidated inside the booking transaction with the counselor row locked; the unique
 * `active_slot` column is the last line of defence against two active bookings of one slot.
 */
class AppointmentService
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly ApprovalWorkflow $history,
        private readonly CounselingNotifier $notify,
        private readonly CenterAccess $access,
        private readonly MeetingProviders $meetings,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<string>  $share  profile sections the member shares with the center (optional)
     *
     * @throws InvalidArgumentException('counselor'|'method'|'limit'|'slot'|'overlap')
     */
    public function book(User $member, Counselor $counselor, ConsultationMethod $method, CarbonImmutable $start, ?CaseTopic $topic, ?string $note, array $share = [], bool $shareContact = false): CounselingAppointment
    {
        $start = $start->setTimezone(config('app.timezone'));
        abort_unless($member->isMember() && $member->isActive(), 403);
        $share = array_values(array_intersect($share, array_keys(CounselingService::SCOPES)));

        try {
            $appointment = DB::transaction(function () use ($member, $counselor, $method, $start, $topic, $note, $share, $shareContact) {
                User::lockForUpdate()->findOrFail($member->id);
                $counselor = $this->lockProvider($counselor->counseling_center_id, $counselor->id, $method);

                $active = CounselingAppointment::where('member_id', $member->id)->whereIn('status', [A::Pending->value, A::Confirmed->value]);
                if ((clone $active)->count() >= (int) setting('counseling.member_max_active')) {
                    throw new InvalidArgumentException('limit');
                }
                if (! $this->availability->isAvailable($counselor, $method, $start)) {
                    throw new InvalidArgumentException('slot');
                }
                $config = $counselor->method($method);
                $end = $start->addMinutes($config->session_minutes);
                $this->checkMemberOverlap($member->id, $start, $end);

                $case = null;
                if ($share !== []) {
                    $case = CounselingCase::create([
                        'member_id' => $member->id, 'counseling_center_id' => $counselor->counseling_center_id, 'counselor_id' => $counselor->id,
                        'status' => CaseStatus::Requested, 'topic' => $topic ?? CaseTopic::Other, 'member_note' => filled($note) ? trim($note) : null, 'created_by' => $member->id,
                    ]);
                    CounselingConsent::create(['counseling_case_id' => $case->id, 'member_id' => $member->id, 'scope' => $share, 'granted_at' => now()]);
                }

                $appointment = CounselingAppointment::forceCreate([
                    'member_id' => $member->id, 'counseling_center_id' => $counselor->counseling_center_id, 'counselor_id' => $counselor->id,
                    'counseling_case_id' => $case?->id, 'method' => $method, 'starts_at' => $start, 'ends_at' => $end,
                    'contact_shared_at' => $shareContact ? now() : null,
                    'status' => A::Pending, 'topic' => $topic, 'member_note' => filled($note) ? mb_substr(trim($note), 0, 1000) : null,
                    'location_text' => $config->locationText(),
                    'active_slot' => CounselingAppointment::slotKey($counselor->id, $start),
                ]);
                $this->history->record('appointment', $appointment->id, $appointment->counseling_center_id, null, A::Pending->value, $member);

                return $appointment;
            });
        } catch (UniqueConstraintViolationException) {
            throw new InvalidArgumentException('slot');
        }

        $this->audit->log('counseling.appointment_booked', $appointment, ['counselor' => $counselor->id, 'method' => $method->value, 'shared' => $share, 'contact_shared' => $shareContact], $member);
        $this->notify->bookingHandlers($appointment, 'درخواست نوبت تازه برای '.$counselor->displayName().': '.$appointment->when().'.', 'center_new_booking');

        return $appointment;
    }

    public function confirm(CounselingAppointment $appointment, User $actor): void
    {
        $this->transition($appointment, $actor, [A::Pending], A::Confirmed, null, function (CounselingAppointment $a) use ($actor) {
            if ($a->starts_at->isPast()) {
                throw new InvalidArgumentException('past');
            }
            $a->forceFill(['decided_by' => $actor->id, 'decided_at' => now(), 'meeting_link' => $this->meetings->linkFor($a)]);
            if ($a->case && $a->case->status === CaseStatus::Requested) {
                $a->case->forceFill(['status' => CaseStatus::Accepted])->save();
            }
        });
        $this->notify->member($appointment, "نوبت مشاوره شما با {$appointment->counselor->displayName()} تأیید شد: {$appointment->when()}.");
    }

    public function reject(CounselingAppointment $appointment, User $actor, string $reason): void
    {
        $this->requireText($reason);
        $this->transition($appointment, $actor, [A::Pending], A::Rejected, $reason, function (CounselingAppointment $a) use ($actor, $reason) {
            $a->forceFill(['decided_by' => $actor->id, 'decided_at' => now(), 'cancel_reason' => mb_substr(trim($reason), 0, 500)]);
            $this->closeCase($a, CaseStatus::Declined);
        });
        $this->notify->member($appointment, "درخواست نوبت مشاوره شما با {$appointment->counselor->displayName()} پذیرفته نشد.");
    }

    /** The member cancels: pending at any time, confirmed until `cancel_min_hours` before the start. */
    public function cancelByMember(CounselingAppointment $appointment, User $member, ?string $reason = null): void
    {
        abort_unless($appointment->member_id === $member->id, 404);
        $this->transition($appointment, $member, [A::Pending, A::Confirmed], A::Cancelled, $reason, function (CounselingAppointment $a) use ($member, $reason) {
            if (! $this->memberMayCancel($a)) {
                throw new InvalidArgumentException('too_late');
            }
            $this->closeCase($a, CaseStatus::Cancelled);
            $a->forceFill(['cancelled_by' => $member->id, 'cancel_reason' => filled($reason) ? mb_substr(trim($reason), 0, 500) : 'لغو توسط عضو']);
        }, asMember: true);
        $this->notify->bookingHandlers($appointment, 'نوبت '.$appointment->when().' با '.$appointment->counselor->displayName().' توسط عضو لغو شد.');
    }

    public function memberMayCancel(CounselingAppointment $appointment): bool
    {
        return match ($appointment->status) {
            A::Pending => true,
            A::Confirmed => $appointment->starts_at->gt(now()->addHours((int) setting('counseling.cancel_min_hours'))),
            default => false,
        };
    }

    public function cancelByCenter(CounselingAppointment $appointment, User $actor, string $reason): void
    {
        $this->requireText($reason);
        $this->transition($appointment, $actor, [A::Pending, A::Confirmed], A::Cancelled, $reason, function (CounselingAppointment $a) use ($actor, $reason) {
            if ($a->ends_at->isPast()) {
                throw new InvalidArgumentException('past');
            }
            $a->forceFill(['cancelled_by' => $actor->id, 'cancel_reason' => mb_substr(trim($reason), 0, 500)]);
        });
        $this->notify->member($appointment, "نوبت مشاوره شما ({$appointment->when()}) از سوی مرکز لغو شد.");
    }

    public function complete(CounselingAppointment $appointment, User $actor): void
    {
        $this->afterStart($appointment, $actor, A::Completed);
    }

    public function noShow(CounselingAppointment $appointment, User $actor): void
    {
        $this->afterStart($appointment, $actor, A::NoShow);
    }

    /** Moves a pending or confirmed appointment to another free slot of the same counselor. */
    public function reschedule(CounselingAppointment $appointment, User $actor, CarbonImmutable $start): void
    {
        $start = $start->setTimezone(config('app.timezone'));
        $this->authorizeHandler($appointment, $actor);
        $old = $appointment->when();
        try {
            DB::transaction(function () use ($appointment, $actor, $start) {
                User::lockForUpdate()->findOrFail($appointment->member_id);
                $provider = $this->lockProvider($appointment->counseling_center_id, $appointment->counselor_id, $appointment->method);
                $a = CounselingAppointment::lockForUpdate()->findOrFail($appointment->id);
                if (! $a->status->isActive() || $a->starts_at->isPast()) {
                    throw new InvalidArgumentException('state');
                }
                if (! $this->availability->isAvailable($provider, $a->method, $start, $a->id)) {
                    throw new InvalidArgumentException('slot');
                }
                $length = $a->starts_at->diffInMinutes($a->ends_at);
                if ((int) $length !== (int) $provider->method($a->method)->session_minutes) {
                    throw new InvalidArgumentException('slot');
                }
                $this->checkMemberOverlap($a->member_id, $start, $start->addMinutes($length), $a->id);
                $a->forceFill(['starts_at' => $start, 'ends_at' => $start->addMinutes($length), 'active_slot' => CounselingAppointment::slotKey($a->counselor_id, $start)])->save();
                $this->history->record('appointment', $a->id, $a->counseling_center_id, $a->status->value, $a->status->value, $actor, 'تغییر زمان به '.$a->when());
            });
        } catch (UniqueConstraintViolationException) {
            throw new InvalidArgumentException('slot');
        }
        $appointment->refresh();
        $this->audit->log('counseling.appointment_rescheduled', $appointment, ['to' => $start->toDateTimeString()], $actor);
        $this->notify->member($appointment, "زمان نوبت مشاوره شما از {$old} به {$appointment->when()} تغییر کرد.");
    }

    /**
     * The center (manager or the assigned counselor) schedules a session for an open case, e.g.
     * a referral. Same slot rules as a member booking; confirmed directly.
     */
    public function scheduleForCase(CounselingCase $case, User $actor, ConsultationMethod $method, CarbonImmutable $start): CounselingAppointment
    {
        $start = $start->setTimezone(config('app.timezone'));
        $cases = app(CounselingService::class);
        if (! $cases->canAccess($actor, $case)) {
            throw new AuthorizationException;
        }
        $counselor = $case->counselor ?? throw new InvalidArgumentException('counselor');
        try {
            $appointment = DB::transaction(function () use ($case, $actor, $counselor, $method, $start) {
                User::lockForUpdate()->findOrFail($case->member_id);
                $counselor = $this->lockProvider($case->counseling_center_id, $counselor->id, $method);
                $case = CounselingCase::lockForUpdate()->findOrFail($case->id);
                if ($case->counselor_id !== $counselor->id || ! app(CounselingService::class)->canAccess($actor, $case)) {
                    throw new AuthorizationException;
                }
                if (! $this->availability->isAvailable($counselor, $method, $start)) {
                    throw new InvalidArgumentException('slot');
                }
                $config = $counselor->method($method);
                $this->checkMemberOverlap($case->member_id, $start, $start->addMinutes($config->session_minutes));
                $appointment = CounselingAppointment::forceCreate([
                    'member_id' => $case->member_id, 'counseling_center_id' => $case->counseling_center_id, 'counselor_id' => $counselor->id,
                    'counseling_case_id' => $case->id, 'method' => $method, 'starts_at' => $start, 'ends_at' => $start->addMinutes($config->session_minutes),
                    'status' => A::Confirmed, 'topic' => $case->topic, 'location_text' => $config->locationText(),
                    'active_slot' => CounselingAppointment::slotKey($counselor->id, $start),
                    'decided_by' => $actor->id, 'decided_at' => now(),
                ]);
                $appointment->forceFill(['meeting_link' => $this->meetings->linkFor($appointment)])->save();
                $this->history->record('appointment', $appointment->id, $case->counseling_center_id, null, A::Confirmed->value, $actor, 'تعیین وقت از پرونده');
                if (in_array($case->status, [CaseStatus::Requested, CaseStatus::Accepted], true)) {
                    $case->forceFill(['status' => CaseStatus::InProgress])->save();
                }

                return $appointment;
            });
        } catch (UniqueConstraintViolationException) {
            throw new InvalidArgumentException('slot');
        }
        $this->audit->log('counseling.appointment_scheduled', $appointment, ['case' => $case->id], $actor);
        $this->notify->member($appointment, "جلسه مشاوره شما با {$counselor->displayName()} تعیین شد: {$appointment->when()}.");

        return $appointment;
    }

    /** Pending requests whose time has passed are closed (scheduler, every 15 minutes). */
    public function expirePending(): int
    {
        $count = 0;
        CounselingAppointment::where('status', A::Pending->value)->where('starts_at', '<', now())
            ->eachById(function (CounselingAppointment $a) use (&$count) {
                $a = DB::transaction(function () use ($a) {
                    $a = CounselingAppointment::lockForUpdate()->findOrFail($a->id);
                    if ($a->status !== A::Pending || ! $a->starts_at->isPast()) {
                        return null;
                    }
                    $a->forceFill(['status' => A::Cancelled, 'active_slot' => null, 'cancel_reason' => 'بدون پاسخ مرکز تا زمان جلسه'])->save();
                    $this->history->record('appointment', $a->id, $a->counseling_center_id, A::Pending->value, A::Cancelled->value, null, 'بدون پاسخ مرکز تا زمان جلسه');
                    $this->closeCase($a, CaseStatus::Cancelled);

                    return $a;
                });
                if (! $a) {
                    return;
                }
                $this->notify->member($a, "درخواست نوبت {$a->when()} چون مرکز تا زمان جلسه پاسخ نداد، بسته شد.");
                $count++;
            });

        return $count;
    }

    /** Center users of the appointment's center, the counselor themself, or admins. */
    public function canHandle(User $user, CounselingAppointment $appointment): bool
    {
        return $user->can('counseling.manage')
            || $this->access->belongsTo($user, $appointment->counseling_center_id)
            || ($appointment->counselor->user_id !== null && $appointment->counselor->user_id === $user->id);
    }

    /** A booking contact is separate from case access and meeting participation. */
    public function canSeeContact(User $viewer, CounselingAppointment $appointment): bool
    {
        return $appointment->contact_shared_at !== null && $appointment->contactWindowOpen()
            && $this->access->belongsTo($viewer, $appointment->counseling_center_id, 'manage')
            && $appointment->center->isOperational() && $appointment->member->isActive()
            && $appointment->member->mobile_verified_at !== null;
    }

    public function setContactSharing(User $member, int $id, bool $share): void
    {
        DB::transaction(function () use ($member, $id, $share) {
            $appointment = CounselingAppointment::where('member_id', $member->id)->lockForUpdate()->findOrFail($id);
            abort_unless($member->isMember() && $member->isActive() && $appointment->contactWindowOpen(), 403);
            abort_if($share && ! $member->mobile_verified_at, 403);
            $appointment->forceFill(['contact_shared_at' => $share ? now() : null])->save();
            $this->audit->log('counseling.contact_sharing_changed', $appointment, ['shared' => $share], $member);
        });
    }

    /** Meeting details are shown only for confirmed appointments, to their participants. */
    public function canSeeMeeting(User $user, CounselingAppointment $appointment): bool
    {
        return $appointment->status === A::Confirmed
            && ($appointment->member_id === $user->id || $this->canHandle($user, $appointment));
    }

    private function afterStart(CounselingAppointment $appointment, User $actor, A $to): void
    {
        $this->transition($appointment, $actor, [A::Confirmed], $to, null, function (CounselingAppointment $a) {
            if ($a->starts_at->isFuture()) {
                throw new InvalidArgumentException('early');
            }
            if ($a->case && in_array($a->case->status, [CaseStatus::Accepted, CaseStatus::Requested], true)) {
                $a->case->forceFill(['status' => CaseStatus::InProgress])->save();
            }
        });
    }

    /** @param list<A> $from */
    private function transition(CounselingAppointment $appointment, User $actor, array $from, A $to, ?string $message, \Closure $apply, bool $asMember = false): void
    {
        if (! $asMember) {
            $this->authorizeHandler($appointment, $actor);
        }
        DB::transaction(function () use ($appointment, $actor, $from, $to, $message, $apply) {
            if ($to === A::Confirmed) {
                $this->lockProvider($appointment->counseling_center_id, $appointment->counselor_id, $appointment->method);
            }
            $a = CounselingAppointment::with(['counselor', 'case'])->lockForUpdate()->findOrFail($appointment->id);
            if (! in_array($a->status, $from, true)) {
                throw new InvalidArgumentException('state');
            }
            $old = $a->status;
            $apply($a);
            $a->forceFill(['status' => $to, 'active_slot' => $to->isActive() ? $a->active_slot : null])->save();
            $this->history->record('appointment', $a->id, $a->counseling_center_id, $old->value, $to->value, $actor, $message);
            $this->audit->log('counseling.appointment_'.$to->value, $a, ['from' => $old->value], $actor);
        });
        $appointment->refresh();
    }

    /** Lock before any snapshot reads so eligibility and schedules reflect committed changes. */
    private function lockProvider(int $centerId, int $id, ConsultationMethod $method): Counselor
    {
        $center = CounselingCenter::sharedLock()->findOrFail($centerId);
        $provider = Counselor::where('counseling_center_id', $centerId)->lockForUpdate()->findOrFail($id);
        $provider->setRelation('center', $center);
        if (! $provider->isBookable()) {
            throw new InvalidArgumentException('counselor');
        }
        if (! in_array($method, $provider->enabledMethods(), true)) {
            throw new InvalidArgumentException('method');
        }

        return $provider;
    }

    /** Caller holds the member row across all counselors. */
    private function checkMemberOverlap(int $memberId, CarbonImmutable $start, CarbonImmutable $end, ?int $ignore = null): void
    {
        if (CounselingAppointment::where('member_id', $memberId)
            ->whereIn('status', [A::Pending->value, A::Confirmed->value])
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore))
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists()) {
            throw new InvalidArgumentException('overlap');
        }
    }

    private function closeCase(CounselingAppointment $a, CaseStatus $status): void
    {
        if ($a->case && $a->case->status === CaseStatus::Requested) {
            $a->case->forceFill(['status' => $status])->save();
            CounselingConsent::where('counseling_case_id', $a->case->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        }
    }

    private function authorizeHandler(CounselingAppointment $appointment, User $actor): void
    {
        if (! $this->canHandle($actor, $appointment)) {
            throw new AuthorizationException;
        }
    }

    private function requireText(?string $text): void
    {
        if (blank($text)) {
            throw new InvalidArgumentException('reason');
        }
    }
}
