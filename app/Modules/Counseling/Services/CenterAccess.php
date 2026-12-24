<?php

namespace App\Modules\Counseling\Services;

use App\Models\User;
use App\Modules\Counseling\Enums\CenterRole;
use App\Modules\Counseling\Models\CenterUser;
use App\Modules\Counseling\Models\CounselingCenter;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Which center a signed-in user works for, and what they may do there. The center is always
 * resolved from the user (counseling_center_users), never taken from the request.
 */
class CenterAccess
{
    /** @var array<int, CenterUser|false> */
    private array $memo = [];

    public function membership(User $user): ?CenterUser
    {
        $found = $this->memo[$user->id] ??= CenterUser::with('center.city')->where('user_id', $user->id)->first() ?? false;

        return $found ?: null;
    }

    public function center(User $user): ?CounselingCenter
    {
        return $this->membership($user)?->center;
    }

    /**
     * @param  'any'|'manage'|'team'  $level  any = all center users (incl. reception staff)
     *
     * @throws AuthorizationException
     */
    public function require(User $user, string $level = 'any'): CenterUser
    {
        $m = $this->membership($user);
        $ok = $m !== null && $user->isActive() && match ($level) {
            'manage' => $m->role->managesCenter(),
            'team' => $m->role->managesTeam(),
            default => true,
        };
        if (! $ok) {
            throw new AuthorizationException;
        }

        return $m;
    }

    public function belongsTo(User $user, int $centerId, string $level = 'any'): bool
    {
        try {
            return $this->require($user, $level)->counseling_center_id === $centerId;
        } catch (AuthorizationException) {
            return false;
        }
    }

    /** Owners and managers of a center (who receive its notifications). */
    public function managers(int $centerId)
    {
        return User::whereIn('id', CenterUser::where('counseling_center_id', $centerId)
            ->whereIn('role', [CenterRole::Owner->value, CenterRole::Manager->value])->select('user_id'))->get();
    }

    public function forget(): void
    {
        $this->memo = [];
    }
}
