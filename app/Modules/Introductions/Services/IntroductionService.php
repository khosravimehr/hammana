<?php

namespace App\Modules\Introductions\Services;

use App\Models\User;
use App\Modules\Identity\Services\IdentityVerificationService;
use App\Modules\Introductions\Enums\IntroductionStatus as S;
use App\Modules\Introductions\Events\IntroductionAccepted;
use App\Modules\Introductions\Events\IntroductionEnded;
use App\Modules\Introductions\Exceptions\IntroductionRefused;
use App\Modules\Introductions\Models\IntroductionRequest;
use App\Modules\Introductions\Models\IntroductionStateHistory;
use App\Modules\Introductions\Notifications\IntroductionNotice;
use App\Modules\Matching\Services\DiscoveryService;
use App\Modules\Members\Services\RelationshipService;
use App\Modules\Membership\Exceptions\InsufficientCredits;
use App\Modules\Membership\Models\CreditTransaction;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Moderation\Enums\RestrictionType;
use App\Modules\Moderation\Services\ModerationService;
use App\Modules\Notifications\Services\SmsService;
use App\Modules\Questionnaires\Services\ProgressService;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

/**
 * Introduction request lifecycle (ARCHITECTURE §6, §8.4–8.6).
 *
 * Every state change goes through move(), which enforces IntroductionStatus transitions
 * and writes a history row, in the same database transaction as the matching credit
 * ledger entry. Credit keys are per request and action ("intro:{id}:send",
 * "intro:{id}:accept", "intro:{id}:refund"), so no action is ever charged or refunded twice.
 * Both credit accounts are locked in ascending user id before any change.
 */
class IntroductionService
{
    public function __construct(
        private readonly CreditLedger $ledger,
        private readonly IdentityVerificationService $identity,
        private readonly DiscoveryService $discovery,
        private readonly RelationshipService $relationships,
        private readonly SmsService $sms,
        private readonly AuditLogger $audit,
        private readonly MembershipService $memberships,
        private readonly ModerationService $moderation,
    ) {}

    // ── Queries ──────────────────────────────────────────────────────────

    /** The active (pending or accepted) request between two members, if any. */
    public function activeBetween(int $a, int $b): ?IntroductionRequest
    {
        return IntroductionRequest::where('active_pair_key', IntroductionRequest::pairKey($a, $b))->first();
    }

    public function hasAccepted(int $a, int $b): bool
    {
        return $this->activeBetween($a, $b)?->status === S::Accepted;
    }

    /**
     * Why $sender cannot send to $recipient right now, or null when sending is possible.
     * The send() action re-checks everything under locks.
     */
    public function sendBlocker(User $sender, User $recipient): ?IntroductionRefused
    {
        try {
            $this->assertCanSend($sender, $recipient);
        } catch (IntroductionRefused $e) {
            return $e;
        }

        return null;
    }

    // ── Actions ──────────────────────────────────────────────────────────

    /**
     * Sends a request, or, when the recipient already has a pending request to the
     * sender, accepts that one instead (mutual rule, §8.5).
     *
     * @return array{request: IntroductionRequest, mutual: bool}
     *
     * @throws IntroductionRefused
     */
    public function send(User $sender, User $recipient): array
    {
        $this->assertSenderBasics($sender, $recipient);

        if ($reverse = $this->pendingFrom($recipient->id, $sender->id)) {
            return ['request' => $this->accept($reverse, $sender, mutual: true), 'mutual' => true];
        }

        $this->assertCanSend($sender, $recipient);

        try {
            $request = DB::transaction(function () use ($sender, $recipient) {
                $this->ledger->lockAccounts([$sender->id, $recipient->id]);
                $this->assertLimits($sender, $recipient);       // re-checked under the sender's lock

                if ($this->ledger->available($sender->id) < 1) {
                    throw new IntroductionRefused('no_credit');
                }

                $request = IntroductionRequest::create([
                    'sender_id' => $sender->id,
                    'recipient_id' => $recipient->id,
                    'expires_at' => now()->addDays((int) setting('introductions.expiry_days')),
                ]);
                $request->forceFill(['active_pair_key' => IntroductionRequest::pairKey($sender->id, $recipient->id)])->save();
                $this->history($request, null, S::Pending, $sender);

                $tx = $this->ledger->debit($sender->id, "intro:{$request->id}:send", 'introduction', $request->id, $sender);
                $request->forceFill(['sender_credit_tx_id' => $tx->id])->save();

                return $request;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            // A concurrent request between the same pair won the race.
            if ($reverse = $this->pendingFrom($recipient->id, $sender->id)) {
                return ['request' => $this->accept($reverse, $sender, mutual: true), 'mutual' => true];
            }

            throw new IntroductionRefused('active_exists');
        } catch (InsufficientCredits) {
            throw new IntroductionRefused('no_credit');
        }

        $this->notify($recipient, 'received', $sender, $request);
        $this->sms->sendTemplate($recipient->mobile, 'intro_received', [], $recipient->id);

        return ['request' => $request, 'mutual' => false];
    }

    /** @throws IntroductionRefused */
    public function accept(IntroductionRequest $request, User $recipient, bool $mutual = false): IntroductionRequest
    {
        if ($request->recipient_id !== $recipient->id) {
            throw new IntroductionRefused('not_allowed');
        }
        if (! $recipient->isActive()) {
            throw new IntroductionRefused('inactive');
        }
        if ($this->moderation->isRestricted($recipient->id, RestrictionType::Introductions)) {
            throw new IntroductionRefused('restricted');
        }
        if ($request->status === S::Pending && $request->expires_at->lte(now())) {
            $this->expire($request);

            throw new IntroductionRefused('expired');
        }
        if ((bool) setting('identity.required_for_accept') && ! $this->identity->isFullyVerified($recipient)) {
            throw new IntroductionRefused('identity_accept');
        }
        if (! $this->memberships->isActive($recipient->id)) {
            throw new IntroductionRefused('membership_accept');
        }
        if ($this->relationships->blockedEitherWay($request->sender_id, $recipient->id)) {
            throw new IntroductionRefused('not_eligible');
        }

        try {
            $request = DB::transaction(function () use ($request, $recipient, $mutual) {
                $this->ledger->lockAccounts([$request->sender_id, $request->recipient_id]);
                $request = IntroductionRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

                if ($request->status !== S::Pending) {
                    throw new IntroductionRefused('not_pending');
                }

                $tx = $this->ledger->debit($recipient->id, "intro:{$request->id}:accept", 'introduction', $request->id, $recipient);
                $this->move($request, S::Accepted, $recipient, $mutual ? 'mutual' : null, [
                    'responded_at' => now(), 'recipient_credit_tx_id' => $tx->id, 'mutual' => $mutual,
                ]);

                return $request;
            }, 3);
        } catch (InsufficientCredits) {
            throw new IntroductionRefused('no_credit_accept');
        }

        $sender = $request->sender;
        $this->notify($sender, 'accepted', $recipient, $request);
        $this->sms->sendTemplate($sender->mobile, 'intro_accepted', [], $sender->id);
        IntroductionAccepted::dispatch($request);   // opens the conversation

        return $request;
    }

    /** Recipient declines. Refunds the sender only when introductions.refund_on_reject is on. */
    public function reject(IntroductionRequest $request, User $recipient): IntroductionRequest
    {
        if ($request->recipient_id !== $recipient->id) {
            throw new IntroductionRefused('not_allowed');
        }

        $request = $this->finish($request, S::Rejected, $recipient, null, (bool) setting('introductions.refund_on_reject'), ['responded_at' => now()]);
        $this->notify($request->sender, 'rejected', $recipient, $request);

        return $request;
    }

    /** Sender withdraws a pending request: the credit comes back. */
    public function cancel(IntroductionRequest $request, User $sender): IntroductionRequest
    {
        if ($request->sender_id !== $sender->id) {
            throw new IntroductionRefused('not_allowed');
        }

        return $this->finish($request, S::Cancelled, $sender, null, refund: true);
    }

    /** Either party ends an accepted introduction. No refund. */
    public function withdraw(IntroductionRequest $request, User $actor, ?string $reason = null): IntroductionRequest
    {
        if (! $request->involves($actor->id) || $request->status !== S::Accepted) {
            throw new IntroductionRefused('not_allowed');
        }

        $request = $this->finish($request, S::Withdrawn, $actor, $reason, refund: false, extra: ['ended_at' => now()]);
        $other = $request->sender_id === $actor->id ? $request->recipient : $request->sender;
        $this->notify($other, 'ended', $actor, $request);

        return $request;
    }

    /** Staff closes a pending or accepted introduction (introductions.manage), with a reason. */
    public function adminClose(IntroductionRequest $request, User $admin, string $reason): IntroductionRequest
    {
        if (! $admin->can('introductions.manage')) {
            throw new AuthorizationException;
        }

        $request = $this->finish($request, S::Closed, $admin, trim($reason), refund: $request->status === S::Pending, extra: ['ended_at' => now()]);
        $this->audit->log('introduction.closed', $request, ['reason' => $reason, 'sender' => $request->sender_id, 'recipient' => $request->recipient_id], $admin);

        return $request;
    }

    /**
     * System closure when a member is suspended or one member blocks the other.
     * A pending request refunds its sender unless the sender caused the closure.
     */
    public function closeActiveFor(int $userId, string $reason, ?int $counterpartId = null, ?int $causedBy = null): int
    {
        $requests = IntroductionRequest::whereNotNull('active_pair_key')
            ->where(fn ($q) => $q->where('sender_id', $userId)->orWhere('recipient_id', $userId))
            ->when($counterpartId, fn ($q) => $q->where('active_pair_key', IntroductionRequest::pairKey($userId, $counterpartId)))
            ->get();

        foreach ($requests as $request) {
            try {
                $this->finish($request, S::Closed, null, $reason, refund: $request->status === S::Pending && $request->sender_id !== $causedBy, extra: ['ended_at' => now()]);
            } catch (IntroductionRefused) {
                // Already finished concurrently.
            }
        }

        return $requests->count();
    }

    /** Scheduler: pending requests past expires_at become expired; the sender is refunded. */
    public function expireDue(): int
    {
        $count = 0;
        IntroductionRequest::where('status', S::Pending->value)->where('expires_at', '<=', now())->limit(500)->get()
            ->each(function (IntroductionRequest $r) use (&$count) {
                $count += $this->expire($r) ? 1 : 0;
            });

        return $count;
    }

    // ── Internals ────────────────────────────────────────────────────────

    private function expire(IntroductionRequest $request): bool
    {
        try {
            $request = $this->finish($request, S::Expired, null, null, refund: true);
        } catch (IntroductionRefused) {
            return false;
        }
        $this->notify($request->sender, 'expired', $request->recipient, $request);

        return true;
    }

    /**
     * Moves a request to a final (or withdrawn/closed) state, optionally refunding the
     * sender's send credit, in one transaction.
     */
    private function finish(IntroductionRequest $request, S $to, ?User $actor, ?string $reason, bool $refund, array $extra = []): IntroductionRequest
    {
        $wasAccepted = false;

        $request = DB::transaction(function () use ($request, $to, $actor, $reason, $refund, $extra, &$wasAccepted) {
            $this->ledger->lockAccounts([$request->sender_id, $request->recipient_id]);
            $request = IntroductionRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (! $request->status->canBecome($to)) {
                throw new IntroductionRefused($request->status === S::Pending ? 'not_allowed' : 'not_pending');
            }

            $wasAccepted = $request->status === S::Accepted;
            $this->move($request, $to, $actor, $reason, $extra);

            if ($refund && $request->sender_credit_tx_id) {
                $debit = CreditTransaction::find($request->sender_credit_tx_id);
                if ($debit) {
                    $this->ledger->refund($debit, "intro:{$request->id}:refund", $actor, $to->label());
                }
            }

            return $request;
        }, 3);

        if ($wasAccepted) {
            IntroductionEnded::dispatch($request);   // e.g. the conversation becomes read-only
        }

        return $request;
    }

    private function move(IntroductionRequest $request, S $to, ?User $actor, ?string $reason, array $extra = []): void
    {
        $from = $request->status;
        if (! $from->canBecome($to)) {
            throw new LogicException("Illegal introduction transition {$from->value} → {$to->value}.");
        }

        $request->forceFill([
            ...$extra,
            'status' => $to,
            'active_pair_key' => $to->isActive() ? IntroductionRequest::pairKey($request->sender_id, $request->recipient_id) : null,
            'end_reason' => $to->isActive() ? $request->end_reason : ($reason ?? $request->end_reason),
        ])->save();

        $this->history($request, $from, $to, $actor, $reason);
    }

    private function history(IntroductionRequest $request, ?S $from, S $to, ?User $actor, ?string $reason = null): void
    {
        IntroductionStateHistory::create([
            'introduction_request_id' => $request->id,
            'from_status' => $from, 'to_status' => $to,
            'actor_id' => $actor?->id, 'reason' => $reason,
        ]);
    }

    private function pendingFrom(int $senderId, int $recipientId): ?IntroductionRequest
    {
        return IntroductionRequest::where(['sender_id' => $senderId, 'recipient_id' => $recipientId, 'status' => S::Pending->value])
            ->where('expires_at', '>', now())->first();
    }

    /** Checks that apply to both a new request and a mutual acceptance. */
    private function assertSenderBasics(User $sender, User $recipient): void
    {
        if ($sender->id === $recipient->id) {
            throw new IntroductionRefused('not_eligible');
        }
        if (! $sender->isActive() || ! $sender->isMember()) {
            throw new IntroductionRefused('inactive');
        }
        if ($this->moderation->isRestricted($sender->id, RestrictionType::Introductions)) {
            throw new IntroductionRefused('restricted');
        }
        if ($this->discovery->browseBlocker($sender) !== null) {
            throw new IntroductionRefused('profile_incomplete');
        }
        if ((bool) setting('compatibility.basic_required_for_requests') && ! app(ProgressService::class)->basicComplete($sender)) {
            throw new IntroductionRefused('questionnaire');
        }
        if (! $this->identity->isFullyVerified($sender)) {
            throw new IntroductionRefused('identity');
        }
        if (! $this->memberships->isActive($sender->id)) {
            throw new IntroductionRefused('membership');
        }
        if (! $this->discovery->canView($sender, $recipient)) {
            throw new IntroductionRefused('not_eligible');
        }
    }

    private function assertCanSend(User $sender, User $recipient): void
    {
        $this->assertSenderBasics($sender, $recipient);

        if ($this->pendingFrom($recipient->id, $sender->id)) {
            return; // sending becomes accepting (mutual rule); credit is checked on acceptance
        }

        $this->assertLimits($sender, $recipient);

        if ($this->ledger->available($sender->id) < 1) {
            throw new IntroductionRefused('no_credit');
        }
    }

    private function assertLimits(User $sender, User $recipient): void
    {
        if ($this->activeBetween($sender->id, $recipient->id)) {
            throw new IntroductionRefused('active_exists');
        }

        $cooldownDays = (int) setting('introductions.rejection_cooldown_days');
        $lastRejection = IntroductionRequest::where(['sender_id' => $sender->id, 'recipient_id' => $recipient->id, 'status' => S::Rejected->value])
            ->where('responded_at', '>', now()->subDays($cooldownDays))->max('responded_at');
        if ($lastRejection !== null) {
            $left = (int) ceil(now()->diffInDays(Carbon::parse($lastRejection)->addDays($cooldownDays), true));
            throw new IntroductionRefused('cooldown', ['days' => fa_num(max(1, $left))]);
        }

        $sent = IntroductionRequest::where('sender_id', $sender->id);
        if ((clone $sent)->where('status', S::Pending->value)->count() >= (int) setting('introductions.max_pending_outgoing')) {
            throw new IntroductionRefused('pending_limit');
        }
        if ((clone $sent)->where('created_at', '>', now()->subDay())->count() >= (int) setting('introductions.max_daily_outgoing')) {
            throw new IntroductionRefused('daily_limit');
        }
        if ((clone $sent)->where('created_at', '>', now()->subWeek())->count() >= (int) setting('introductions.max_weekly_outgoing')) {
            throw new IntroductionRefused('weekly_limit');
        }
    }

    private function notify(User $user, string $kind, User $other, IntroductionRequest $request): void
    {
        try {
            $user->notify(new IntroductionNotice($kind, $other->first_name, $request->id));
        } catch (Throwable $e) {
            report($e); // a notification failure never undoes a committed state change
        }
    }
}
