<?php

namespace App\Modules\Family\Services;

use App\Models\User;
use App\Modules\Family\Models\FamilyParticipant;
use App\Modules\Family\Models\FamilyPermissionEvent;
use App\Modules\Introductions\Models\IntroductionRequest;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Notifications\Services\SmsService;
use App\Support\Audit\AuditLogger;
use App\Support\Iran\Mobile;
use App\Support\KeyedHash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Optional family participation (spec §14, ARCHITECTURE §8.13). A member invites a
 * relative by mobile and chooses what they may see; the relative only ever reads. Messages,
 * identity data and contact details are never shared. Every consent change is logged.
 */
class FamilyService
{
    public const SECTIONS = [
        'profile' => 'اطلاعات پروفایل (سن، شهر، تحصیلات، شغل، معرفی)',
        'photo' => 'عکس پروفایل',
        'questionnaire' => 'پاسخ‌های پرسشنامه',
        'introductions' => 'تعداد درخواست‌ها و مشخصات محدود فرستندگان درخواست‌های دریافتی در انتظار یا پذیرفته‌شده و فعال (نام کوچک، سن، شهر، تحصیلات و وضعیت تأهل)',
    ];

    public const MAX_ACTIVE = 3;

    public function __construct(private readonly SmsService $sms, private readonly AuditLogger $audit) {}

    /**
     * @param  list<string>  $sections
     * @return array{participant: FamilyParticipant, token: string}
     *
     * @throws InvalidArgumentException invalid | self | duplicate | limit | sections
     */
    public function invite(User $member, string $name, string $relation, string $mobileInput, array $sections): array
    {
        $mobile = Mobile::normalize($mobileInput) ?? throw new InvalidArgumentException('invalid');
        if ($mobile === $member->mobile) {
            throw new InvalidArgumentException('self');
        }
        $sections = $this->sections($sections);
        $hash = KeyedHash::make('family-mobile', $mobile);

        $live = FamilyParticipant::where('member_id', $member->id)->whereIn('status', ['invited', 'active']);
        if ((clone $live)->where('mobile_hash', $hash)->exists()) {
            throw new InvalidArgumentException('duplicate');
        }
        if ($live->count() >= self::MAX_ACTIVE) {
            throw new InvalidArgumentException('limit');
        }

        $token = Str::random(40);

        $participant = DB::transaction(function () use ($member, $name, $relation, $mobile, $hash, $token, $sections) {
            $participant = FamilyParticipant::create([
                'member_id' => $member->id, 'name' => trim($name), 'relation' => $relation,
                'mobile_hash' => $hash, 'mobile_masked' => Mobile::mask($mobile),
                'token_hash' => hash('sha256', $token), 'permissions' => $sections,
            ]);
            $this->event($participant, 'invited', $member);

            return $participant;
        });

        $this->sms->sendTemplate($mobile, 'family_invite', ['member' => $member->first_name, 'link' => route('family.join', $token)], $member->id);
        $this->audit->log('family.invited', $member, ['participant_id' => $participant->id, 'sections' => $sections], $member);

        return ['participant' => $participant, 'token' => $token];
    }

    public function findInvitation(string $token): ?FamilyParticipant
    {
        return FamilyParticipant::with('member')->where('token_hash', hash('sha256', $token))->where('status', 'invited')->first();
    }

    /** The relative accepts with an account whose mobile is the invited one. */
    public function accept(FamilyParticipant $participant, User $relative): void
    {
        if ($participant->status !== 'invited' || ! hash_equals($participant->mobile_hash, KeyedHash::make('family-mobile', $relative->mobile))) {
            throw new InvalidArgumentException('mismatch');
        }
        if ($relative->id === $participant->member_id) {
            throw new InvalidArgumentException('self');
        }

        DB::transaction(function () use ($participant, $relative) {
            $participant->forceFill(['user_id' => $relative->id, 'status' => 'active', 'accepted_at' => now()])->save();
            $relative->assignRole('family');
            $this->event($participant, 'accepted', $relative);
        });
    }

    /** @param list<string> $sections */
    public function updatePermissions(FamilyParticipant $participant, User $member, array $sections): void
    {
        $this->assertOwner($participant, $member);
        $sections = $this->sections($sections);
        if ($participant->status === 'revoked') {
            throw new InvalidArgumentException('revoked');
        }

        DB::transaction(function () use ($participant, $member, $sections) {
            $participant->forceFill(['permissions' => $sections])->save();
            $this->event($participant, 'permissions_changed', $member);
        });
    }

    /** The member (or the relative, leaving) ends the participation. Immediate. */
    public function revoke(FamilyParticipant $participant, User $actor): void
    {
        if ($actor->id !== $participant->member_id && $actor->id !== $participant->user_id) {
            abort(404);
        }
        if ($participant->status === 'revoked') {
            return;
        }

        DB::transaction(function () use ($participant, $actor) {
            $participant->forceFill(['status' => 'revoked', 'revoked_at' => now()])->save();
            $this->event($participant, 'revoked', $actor);
        });
        $this->audit->log('family.revoked', $participant->member, ['participant_id' => $participant->id], $actor);
    }

    /** Only an active introduction grant can expose these five display fields. */
    public function incomingProfiles(User $relative, int $participantId): array
    {
        $grant = FamilyParticipant::where(['user_id' => $relative->id, 'status' => 'active'])->find($participantId);
        if (! $grant?->can('introductions') || ! $relative->isActive() || ! $relative->hasRole('family') || ! $grant->member->isActive()) {
            return [];
        }

        $viewers = [$relative->id, $grant->member_id];
        // The reply deadline only applies while the recipient is deciding.
        $incoming = IntroductionRequest::select('sender_id')
            ->where('recipient_id', $grant->member_id)
            ->where(fn ($q) => $q->where('status', 'accepted')
                ->orWhere(fn ($pending) => $pending->where('status', 'pending')->where('expires_at', '>', now())));

        return MemberProfile::select(['user_id', 'birth_date', 'city_id', 'education', 'marital_status'])
            ->with(['user:id,first_name', 'city:id,name'])
            ->whereIn('user_id', $incoming)->whereNotIn('user_id', $viewers)
            ->whereHas('user', fn ($q) => $q->where('status', 'active')->role('member'))
            ->whereNotIn('user_id', DB::table('blocked_members')->select('blocked_user_id')->whereIn('user_id', $viewers))
            ->whereNotIn('user_id', DB::table('blocked_members')->select('user_id')->whereIn('blocked_user_id', $viewers))
            ->get()->map(fn (MemberProfile $profile) => [
                'first_name' => $profile->user->first_name,
                'age' => $profile->age(),
                'city' => $profile->city?->name,
                'education' => $profile->education?->label(),
                'marital_status' => $profile->marital_status?->label(),
            ])->all();
    }

    /** Active participations a relative can open. */
    public function viewableBy(User $relative)
    {
        return FamilyParticipant::with('member')->where(['user_id' => $relative->id, 'status' => 'active'])->get();
    }

    private function event(FamilyParticipant $participant, string $event, ?User $actor): void
    {
        FamilyPermissionEvent::create([
            'family_participant_id' => $participant->id, 'event' => $event,
            'permissions' => $participant->permissions, 'actor_id' => $actor?->id,
        ]);
    }

    /** @return list<string> */
    private function sections(array $sections): array
    {
        $sections = array_values(array_unique(array_intersect($sections, array_keys(self::SECTIONS))));
        if ($sections === []) {
            throw new InvalidArgumentException('sections');
        }

        return $sections;
    }

    private function assertOwner(FamilyParticipant $participant, User $member): void
    {
        abort_unless($participant->member_id === $member->id, 404);
    }
}
