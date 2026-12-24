<?php

namespace App\Modules\Counseling\Services;

use App\Models\User;
use App\Modules\Counseling\Enums\ApprovalStatus;
use App\Modules\Counseling\Enums\CaseStatus as S;
use App\Modules\Counseling\Enums\CaseTopic;
use App\Modules\Counseling\Models\CounselingCase;
use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\CounselingConsent;
use App\Modules\Counseling\Models\CounselingNote;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Notifications\Notifications\MemberNotice;
use App\Modules\Notifications\Services\SmsService;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Counseling (spec §15). A counselor reaches a case only when it is referred to their
 * center, the member's consent is active, and they are the assigned counselor or the
 * center manager. Counselors never browse members. The member always sees which center
 * and counselor can access their information, and can revoke consent at any time.
 */
class CounselingService
{
    /** Sections a member may share with a center. Identity and contact data never are. */
    public const SCOPES = [
        'profile' => 'اطلاعات پروفایل (سن، شهر، تحصیلات، شغل، وضعیت تأهل، معرفی)',
        'questionnaire' => 'پاسخ‌های پرسشنامه',
    ];

    public function __construct(private readonly SmsService $sms, private readonly AuditLogger $audit, private readonly CenterAccess $access) {}

    // ── Member side ─────────────────────────────────────────────────────

    /** @param list<string> $scope */
    public function request(User $member, CounselingCenter $center, ?Counselor $counselor, CaseTopic $topic, ?string $note, array $scope): CounselingCase
    {
        abort_unless($center->isOperational() && $member->isMember(), 404);
        if ($counselor && ($counselor->counseling_center_id !== $center->id || ! $counselor->isBookable())) {
            throw new InvalidArgumentException('counselor');
        }
        $scope = $this->scope($scope);

        $case = DB::transaction(function () use ($member, $center, $counselor, $topic, $note, $scope) {
            $case = CounselingCase::create([
                'member_id' => $member->id, 'counseling_center_id' => $center->id, 'counselor_id' => $counselor?->id,
                'status' => S::Requested, 'topic' => $topic, 'member_note' => filled($note) ? trim($note) : null, 'created_by' => $member->id,
            ]);
            CounselingConsent::create(['counseling_case_id' => $case->id, 'member_id' => $member->id, 'scope' => $scope, 'granted_at' => now()]);

            return $case;
        });

        $this->audit->log('counseling.requested', $member, ['case_id' => $case->id, 'center_id' => $center->id, 'scope' => $scope], $member);
        $this->notifyCenter($case, 'درخواست مشاوره تازه‌ای برای مرکز شما ثبت شد.');

        return $case;
    }

    /** Staff refers a member; nothing is shared until the member consents. */
    public function refer(User $staff, User $member, CounselingCenter $center, CaseTopic $topic, ?string $note): CounselingCase
    {
        if (! $staff->can('counseling.manage')) {
            throw new AuthorizationException;
        }

        $case = CounselingCase::create([
            'member_id' => $member->id, 'counseling_center_id' => $center->id, 'status' => S::AwaitingConsent,
            'topic' => $topic, 'member_note' => $note, 'created_by' => $staff->id,
        ]);
        $this->audit->log('counseling.referred', $member, ['case_id' => $case->id, 'center_id' => $center->id], $staff);
        $this->notifyMember($case, "پیشنهاد مشاوره با «{$center->name}» برای شما ثبت شد. تا رضایت ندهید، اطلاعاتی با مرکز به اشتراک گذاشته نمی‌شود.");

        return $case;
    }

    /** @param list<string> $scope */
    public function consent(CounselingCase $case, User $member, array $scope): void
    {
        $this->assertMember($case, $member);
        if ($case->status !== S::AwaitingConsent) {
            throw new InvalidArgumentException('state');
        }
        $scope = $this->scope($scope);

        DB::transaction(function () use ($case, $member, $scope) {
            CounselingConsent::create(['counseling_case_id' => $case->id, 'member_id' => $member->id, 'scope' => $scope, 'granted_at' => now()]);
            $case->forceFill(['status' => S::Requested])->save();
        });
        $this->audit->log('counseling.consented', $member, ['case_id' => $case->id, 'scope' => $scope], $member);
        $this->notifyCenter($case, 'عضو به ارجاع مشاوره رضایت داد.');
    }

    /** Revokes consent: access ends immediately and the case is closed. Notes are retained. */
    public function revokeConsent(CounselingCase $case, User $member): void
    {
        $this->assertMember($case, $member);

        DB::transaction(function () use ($case) {
            $case->appointments()->whereNotNull('contact_shared_at')->update(['contact_shared_at' => null]);
            CounselingConsent::where('counseling_case_id', $case->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            if ($case->status->isOpen() || $case->status === S::AwaitingConsent) {
                $case->forceFill(['status' => S::Cancelled, 'status_note' => 'لغو رضایت توسط عضو'])->save();
            }
        });
        $this->audit->log('counseling.consent_revoked', $member, ['case_id' => $case->id], $member);
    }

    // ── Center side ─────────────────────────────────────────────────────

    /** The approved, active counselor profile behind a counselor login. */
    public function counselorFor(User $user): ?Counselor
    {
        return Counselor::with('center')->where(['user_id' => $user->id, 'is_active' => true])
            ->where('status', ApprovalStatus::Approved->value)->first();
    }

    /** Owners and managers of the case's center (reception staff never see case data). */
    public function managesCenterOf(User $user, CounselingCase $case): bool
    {
        return $this->access->belongsTo($user, $case->counseling_center_id, 'manage');
    }

    /** Can this user open the case right now? Center managers, or the assigned counselor. */
    public function canAccess(User $user, CounselingCase $case): bool
    {
        if ($case->status === S::AwaitingConsent || ! $case->activeConsent()->exists()) {
            return false;
        }
        if ($this->managesCenterOf($user, $case)) {
            return $case->center->status !== ApprovalStatus::Suspended;
        }
        $counselor = $this->counselorFor($user);

        return $counselor !== null && $counselor->center->isOperational()
            && $case->counseling_center_id === $counselor->counseling_center_id && $case->counselor_id === $counselor->id;
    }

    /** Cases a user may see: all of their center's (managers) or their own (counselors), with active consent. */
    public function casesFor(User $user)
    {
        $base = CounselingCase::with(['member', 'counselor'])->where('status', '!=', S::AwaitingConsent->value)->whereHas('activeConsent');
        $membership = $this->access->membership($user);
        if ($membership !== null && $membership->role->managesCenter()) {
            return $base->where('counseling_center_id', $membership->counseling_center_id);
        }
        $counselor = $this->counselorFor($user);
        if ($counselor === null) {
            return CounselingCase::query()->whereRaw('1 = 0');
        }

        return $base->where(['counseling_center_id' => $counselor->counseling_center_id, 'counselor_id' => $counselor->id]);
    }

    public function accept(CounselingCase $case, User $manager, int $counselorId): void
    {
        $this->assertManager($case, $manager);
        if ($case->status !== S::Requested) {
            throw new InvalidArgumentException('state');
        }
        $counselor = Counselor::where(['id' => $counselorId, 'counseling_center_id' => $case->counseling_center_id, 'is_active' => true])
            ->where('status', ApprovalStatus::Approved->value)->firstOrFail();

        $case->forceFill(['status' => S::Accepted, 'counselor_id' => $counselor->id])->save();
        $this->audit->log('counseling.accepted', $case->member, ['case_id' => $case->id, 'counselor_id' => $counselor->id], $manager);
        $this->notifyMember($case, "درخواست مشاوره شما توسط «{$case->center->name}» پذیرفته شد. مشاور: {$counselor->displayName()}.");
    }

    public function decline(CounselingCase $case, User $manager, string $reason): void
    {
        $this->assertManager($case, $manager);
        if ($case->status !== S::Requested) {
            throw new InvalidArgumentException('state');
        }

        $case->forceFill(['status' => S::Declined, 'status_note' => mb_substr(trim($reason), 0, 500)])->save();
        CounselingConsent::where('counseling_case_id', $case->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $this->notifyMember($case, "درخواست مشاوره شما توسط «{$case->center->name}» پذیرفته نشد.");
    }

    public function complete(CounselingCase $case, User $counselorUser, ?string $note): void
    {
        $this->assertAccess($case, $counselorUser);
        if (! in_array($case->status, [S::Accepted, S::InProgress], true)) {
            throw new InvalidArgumentException('state');
        }

        $case->forceFill(['status' => S::Completed, 'status_note' => $note ? mb_substr(trim($note), 0, 500) : null])->save();
        $this->notifyMember($case, 'مشاوره شما پایان یافت. می‌توانید دسترسی مرکز به اطلاعاتتان را از صفحه مشاوره لغو کنید.');
    }

    public function addNote(CounselingCase $case, User $author, string $body): CounselingNote
    {
        $this->assertAccess($case, $author);
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 5000) {
            throw new InvalidArgumentException('body');
        }

        return CounselingNote::create(['counseling_case_id' => $case->id, 'author_id' => $author->id, 'body' => $body]);
    }

    /** @return list<string> */
    private function scope(array $scope): array
    {
        $scope = array_values(array_unique(array_intersect($scope, array_keys(self::SCOPES))));
        if ($scope === []) {
            throw new InvalidArgumentException('scope');
        }

        return $scope;
    }

    private function assertMember(CounselingCase $case, User $member): void
    {
        abort_unless($case->member_id === $member->id, 404);
    }

    private function assertAccess(CounselingCase $case, User $user): void
    {
        if (! $this->canAccess($user, $case)) {
            throw new AuthorizationException;
        }
    }

    private function assertManager(CounselingCase $case, User $user): void
    {
        if (! $this->managesCenterOf($user, $case) || ! $case->activeConsent()->exists()) {
            throw new AuthorizationException;
        }
    }

    private function notifyMember(CounselingCase $case, string $message): void
    {
        $case->member->notify(new MemberNotice('counseling', $message, route('counseling')));
        $this->sms->sendTemplate($case->member->mobile, 'counseling_update', [], $case->member_id);
    }

    private function notifyCenter(CounselingCase $case, string $message): void
    {
        $this->access->managers($case->counseling_center_id)
            ->each(fn (User $u) => $u->notify(new MemberNotice('counseling', $message, route('counselor.index'))));
    }
}
