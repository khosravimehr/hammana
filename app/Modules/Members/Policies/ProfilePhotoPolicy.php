<?php

namespace App\Modules\Members\Policies;

use App\Models\User;
use App\Modules\Family\Models\FamilyParticipant;
use App\Modules\Identity\Services\IdentityVerificationService;
use App\Modules\Members\Enums\PhotoStatus;
use App\Modules\Members\Enums\PhotoVisibility;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Models\ProfilePhoto;
use Illuminate\Support\Facades\DB;

/**
 * Who may see a photo (ARCHITECTURE §8.11):
 * - the owner, while the file exists;
 * - staff with photos.moderate or members.view;
 * - another active member, only for an approved photo of an active owner, according
 *   to the owner's visibility setting.
 */
class ProfilePhotoPolicy
{
    public function __construct(private readonly IdentityVerificationService $identity) {}

    public function view(User $viewer, ProfilePhoto $photo): bool
    {
        if ($photo->path === null) {
            return false;
        }

        if ($viewer->id === $photo->user_id) {
            return true;
        }

        if ($viewer->can('photos.moderate') || $viewer->can('members.view')) {
            return true;
        }

        // A relative the owner shared the photo with (family participation, read-only).
        if ($photo->status === PhotoStatus::Approved && $viewer->isActive()) {
            $participation = FamilyParticipant::where(['member_id' => $photo->user_id, 'user_id' => $viewer->id, 'status' => 'active'])->first();
            if ($participation?->can('photo')) {
                return true;
            }
        }

        if ($photo->status !== PhotoStatus::Approved || ! $viewer->isActive() || ! $viewer->isMember()) {
            return false;
        }

        $owner = $photo->user;
        if (! $owner->isActive()) {
            return false;
        }

        $visibility = MemberProfile::where('user_id', $owner->id)->first('photo_visibility')?->photo_visibility ?? PhotoVisibility::VerifiedMembers;

        return match ($visibility) {
            PhotoVisibility::VerifiedMembers => $this->identity->isFullyVerified($viewer),
            PhotoVisibility::AfterIntroduction => $this->hasAcceptedIntroduction($viewer, $owner),
            PhotoVisibility::Hidden => false,
        };
    }

    private function hasAcceptedIntroduction(User $viewer, User $owner): bool
    {
        return DB::table('introduction_requests')
            ->where('active_pair_key', min($viewer->id, $owner->id).':'.max($viewer->id, $owner->id))
            ->where('status', 'accepted')
            ->exists();
    }
}
