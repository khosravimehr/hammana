<?php

namespace App\Modules\Members\Services;

use App\Models\User;
use App\Modules\Members\Events\MemberBlocked;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Favorites and blocks between members. A block hides both members from each other
 * (discovery, profile pages, and later requests and messages) and removes favorites
 * in both directions.
 */
class RelationshipService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function isFavorite(User $user, int $targetId): bool
    {
        return DB::table('favorites')->where(['user_id' => $user->id, 'target_id' => $targetId])->exists();
    }

    /** @return bool the new state */
    public function toggleFavorite(User $user, int $targetId): bool
    {
        if ($targetId === $user->id || $this->blockedEitherWay($user->id, $targetId)) {
            return false;
        }

        if ($this->isFavorite($user, $targetId)) {
            DB::table('favorites')->where(['user_id' => $user->id, 'target_id' => $targetId])->delete();

            return false;
        }

        DB::table('favorites')->insertOrIgnore(['user_id' => $user->id, 'target_id' => $targetId, 'created_at' => now()]);

        return true;
    }

    /** @return list<int> */
    public function favoriteIds(User $user): array
    {
        return DB::table('favorites')->where('user_id', $user->id)->latest('created_at')->pluck('target_id')->map(fn ($id) => (int) $id)->all();
    }

    public function block(User $user, int $targetId): void
    {
        if ($targetId === $user->id) {
            return;
        }

        DB::transaction(function () use ($user, $targetId) {
            DB::table('blocked_members')->insertOrIgnore(['user_id' => $user->id, 'blocked_user_id' => $targetId, 'created_at' => now()]);
            DB::table('favorites')->where(fn ($q) => $q->where(['user_id' => $user->id, 'target_id' => $targetId]))
                ->orWhere(fn ($q) => $q->where(['user_id' => $targetId, 'target_id' => $user->id]))
                ->delete();
        });

        $this->audit->log('member.blocked', $user, ['blocked_user_id' => $targetId], $user);
        MemberBlocked::dispatch($user, $targetId);
    }

    public function unblock(User $user, int $targetId): void
    {
        if (DB::table('blocked_members')->where(['user_id' => $user->id, 'blocked_user_id' => $targetId])->delete() > 0) {
            $this->audit->log('member.unblocked', $user, ['blocked_user_id' => $targetId], $user);
        }
    }

    public function blockedEitherWay(int $a, int $b): bool
    {
        return DB::table('blocked_members')
            ->where(fn ($q) => $q->where(['user_id' => $a, 'blocked_user_id' => $b]))
            ->orWhere(fn ($q) => $q->where(['user_id' => $b, 'blocked_user_id' => $a]))
            ->exists();
    }

    /** @return list<int> members this user blocked (newest first) */
    public function blockedIds(User $user): array
    {
        return DB::table('blocked_members')->where('user_id', $user->id)->latest('created_at')->pluck('blocked_user_id')->map(fn ($id) => (int) $id)->all();
    }
}
