<?php

namespace App\Modules\Moderation\Services;

use App\Models\User;
use App\Modules\Moderation\Enums\RestrictionType;
use App\Modules\Moderation\Models\MemberRestriction;
use App\Modules\Moderation\Models\MemberWarning;
use App\Modules\Moderation\Models\Report;
use App\Modules\Notifications\Notifications\MemberNotice;
use App\Modules\Notifications\Services\SmsService;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Warnings and restrictions (members.restrict). Suspension, the strongest measure,
 * stays in AccountStatusService (members.suspend).
 */
class ModerationService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SmsService $sms,
    ) {}

    /** @throws AuthorizationException */
    public function warn(User $member, string $message, User $actor, ?Report $report = null): MemberWarning
    {
        $this->guard($member, $actor);
        $message = trim($message);
        if (mb_strlen($message) < 10) {
            throw new InvalidArgumentException('message');
        }

        $warning = DB::transaction(function () use ($member, $message, $actor, $report) {
            $warning = MemberWarning::create([
                'user_id' => $member->id, 'report_id' => $report?->id,
                'message' => mb_substr($message, 0, 1000), 'issued_by' => $actor->id,
            ]);
            $this->audit->log('moderation.warned', $member, ['warning_id' => $warning->id, 'report_id' => $report?->id], $actor);

            return $warning;
        });

        $member->notify(new MemberNotice('warning', 'یک اخطار برای حساب شما ثبت شد. لطفاً آن را در پیشخوان بخوانید.', route('dashboard')));
        $this->sms->sendTemplate($member->mobile, 'member_warning', [], $member->id);

        return $warning;
    }

    public function acknowledge(MemberWarning $warning, User $member): void
    {
        abort_unless($warning->user_id === $member->id, 404);

        if ($warning->acknowledged_at === null) {
            $warning->forceFill(['acknowledged_at' => now()])->save();
        }
    }

    /**
     * @param  int|null  $days  null = until lifted
     *
     * @throws AuthorizationException
     */
    public function restrict(User $member, RestrictionType $type, string $reason, ?int $days, User $actor, ?Report $report = null): MemberRestriction
    {
        $this->guard($member, $actor);
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new InvalidArgumentException('reason');
        }
        if ($days !== null && ($days < 1 || $days > 365)) {
            throw new InvalidArgumentException('days');
        }

        $restriction = DB::transaction(function () use ($member, $type, $reason, $days, $actor, $report) {
            // A new restriction of the same type replaces the running one.
            MemberRestriction::active()->where(['user_id' => $member->id, 'type' => $type->value])
                ->update(['lifted_at' => now(), 'lifted_by' => $actor->id, 'lift_note' => 'جایگزین با محدودیت تازه']);

            $restriction = MemberRestriction::create([
                'user_id' => $member->id, 'report_id' => $report?->id, 'type' => $type,
                'reason' => mb_substr($reason, 0, 500), 'ends_at' => $days ? now()->addDays($days) : null,
                'created_by' => $actor->id,
            ]);
            $this->audit->log('moderation.restricted', $member, [
                'restriction_id' => $restriction->id, 'type' => $type->value, 'days' => $days, 'reason' => $reason, 'report_id' => $report?->id,
            ], $actor);

            return $restriction;
        });

        $until = $restriction->ends_at ? ' تا '.fa_date($restriction->ends_at, 'j F Y') : '';
        $member->notify(new MemberNotice('restriction', $type->memberText().$until, route('dashboard')));
        $this->sms->sendTemplate($member->mobile, 'account_restricted', [], $member->id);

        return $restriction;
    }

    /** @throws AuthorizationException */
    public function lift(MemberRestriction $restriction, User $actor, ?string $note = null): void
    {
        $member = User::findOrFail($restriction->user_id);
        $this->guard($member, $actor);
        if (! $restriction->isActive()) {
            return;
        }

        $restriction->forceFill(['lifted_at' => now(), 'lifted_by' => $actor->id, 'lift_note' => $note ? mb_substr(trim($note), 0, 500) : null])->save();
        $this->audit->log('moderation.restriction_lifted', $member, ['restriction_id' => $restriction->id, 'type' => $restriction->type->value, 'note' => $note], $actor);
        $member->notify(new MemberNotice('restriction', 'محدودیت «'.$restriction->type->label().'» از حساب شما برداشته شد.', route('dashboard')));
    }

    public function isRestricted(int $userId, RestrictionType $type): bool
    {
        return MemberRestriction::active()->where(['user_id' => $userId, 'type' => $type->value])->exists();
    }

    /** @return Collection<int, MemberRestriction> */
    public function activeFor(int $userId): Collection
    {
        return MemberRestriction::active()->where('user_id', $userId)->orderBy('id')->get();
    }

    /** @return Collection<int, MemberWarning> */
    public function unacknowledged(int $userId): Collection
    {
        return MemberWarning::where('user_id', $userId)->whereNull('acknowledged_at')->orderBy('id')->get();
    }

    /** @throws AuthorizationException */
    private function guard(User $member, User $actor): void
    {
        if (! $actor->can('members.restrict') || $member->is($actor) || ! $member->isMember()) {
            throw new AuthorizationException;
        }
        if ($member->isStaff() && ! $actor->hasRole('super_admin')) {
            throw new AuthorizationException;
        }
    }
}
