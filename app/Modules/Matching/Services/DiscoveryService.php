<?php

namespace App\Modules\Matching\Services;

use App\Models\User;
use App\Modules\Identity\Services\IdentityVerificationService;
use App\Modules\Matching\Assessment\CompatibilityScorer;
use App\Modules\Members\Enums\PhotoStatus;
use App\Modules\Members\Enums\PhotoVisibility;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Models\ProfileAttribute;
use App\Modules\Members\Models\ProfilePhoto;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Profile discovery (ARCHITECTURE §8.12): active members with the member role and a
 * complete profile, of the opposite gender, at least the minimum age, not blocked in
 * either direction, and passing every mandatory matching rule both ways.
 * Browsing is free and unlimited. Results never contain contact or identity data.
 */
class DiscoveryService
{
    /** Candidates evaluated per search (most recently active first). */
    public const CANDIDATE_CAP = 600;

    /** Per-instance cap (tests lower it to exercise the batching). */
    public int $candidateCap = self::CANDIDATE_CAP;

    public function __construct(
        private readonly CompatibilityService $compatibility,
        private readonly IdentityVerificationService $identity,
    ) {}

    /** Why the viewer cannot browse yet, or null. */
    public function browseBlocker(User $viewer): ?string
    {
        $profile = MemberProfile::where('user_id', $viewer->id)->first();

        return $profile?->isComplete() && $profile->gender !== null ? null : 'profile_incomplete';
    }

    /** Eligible candidates for the viewer (query on member_profiles as mp joined to users as u). */
    public function eligible(User $viewer): Builder
    {
        return $this->withExclusions($this->pool($viewer), $viewer);
    }

    /** Active, complete, adult profiles of the opposite gender: the cheap, index-friendly part. */
    private function pool(User $viewer): Builder
    {
        // value() would apply the enum cast; read the raw column to compare strings.
        $gender = DB::table('member_profiles')->where('user_id', $viewer->id)->value('gender');
        $opposite = match ($gender) {
            'male' => 'female',
            'female' => 'male',
            default => '__none__',   // no gender yet: nobody is eligible
        };
        $maxBirth = now()->subYears((int) setting('profile.min_age'))->toDateString();

        return DB::table('member_profiles as mp')
            ->join('users as u', 'u.id', '=', 'mp.user_id')
            ->where('u.status', 'active')
            ->whereNotNull('mp.completed_at')
            ->where('mp.gender', $opposite)
            ->where('mp.birth_date', '<=', $maxBirth);
    }

    /** Member role, no active "hidden" restriction, no block in either direction. */
    private function withExclusions(Builder $query, User $viewer): Builder
    {
        return $query
            ->where('u.id', '!=', $viewer->id)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('model_has_roles as mhr')
                ->whereColumn('mhr.model_id', 'u.id')->where('mhr.model_type', User::class)->where('mhr.role_id', $this->memberRoleId()))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('member_restrictions as mr')
                ->whereColumn('mr.user_id', 'u.id')->where('mr.type', 'hidden')->whereNull('mr.lifted_at')
                ->where(fn ($w) => $w->whereNull('mr.ends_at')->orWhere('mr.ends_at', '>', now())))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('blocked_members as b')
                ->where(fn ($w) => $w->where('b.user_id', $viewer->id)->whereColumn('b.blocked_user_id', 'u.id'))
                ->orWhere(fn ($w) => $w->whereColumn('b.user_id', 'u.id')->where('b.blocked_user_id', $viewer->id)));
    }

    private ?int $memberRoleId = null;

    private function memberRoleId(): int
    {
        return $this->memberRoleId ??= (int) DB::table('roles')->where(['name' => 'member', 'guard_name' => 'web'])->value('id');
    }

    public function canView(User $viewer, User $candidate): bool
    {
        if ($viewer->id === $candidate->id) {
            return false;
        }

        // Members with a pending or accepted introduction always see each other while both
        // are active and neither has blocked the other (a block also closes the request).
        $activePair = DB::table('introduction_requests')
            ->where('active_pair_key', min($viewer->id, $candidate->id).':'.max($viewer->id, $candidate->id))->exists();
        if ($activePair) {
            return $viewer->isActive() && $candidate->isActive()
                && ! DB::table('blocked_members')->where(fn ($q) => $q->where(['user_id' => $viewer->id, 'blocked_user_id' => $candidate->id]))
                    ->orWhere(fn ($q) => $q->where(['user_id' => $candidate->id, 'blocked_user_id' => $viewer->id]))->exists();
        }

        if ($this->browseBlocker($viewer) !== null || ! $this->eligible($viewer)->where('u.id', $candidate->id)->exists()) {
            return false;
        }

        return $this->compatibility->forPair($viewer, $candidate)['mandatory_ok'];
    }

    /**
     * @param  array<string, mixed>  $filters  age_min, age_max, province_id, city_id, education[], marital_status[],
     *                                         height_min, height_max, verified_only, with_photo, attr[key]
     * @param  'best'|'newest'  $sort
     */
    public function search(User $viewer, array $filters, string $sort, int $page, int $perPage = 12): LengthAwarePaginator
    {
        $ids = $this->candidateIds($viewer, $filters);

        $compat = $this->compatibility->forCandidates($viewer, $ids);
        $ids = array_values(array_filter($ids, fn ($id) => $compat[$id]['mandatory_ok']));

        if ($sort === 'best') {
            $position = array_flip($ids);
            // The detailed assessment ranks first where both members gave enough answers.
            $rank = fn (int $id) => ($compat[$id]['assessment']['status'] ?? null) === 'complete' ? $compat[$id]['assessment']['score'] : ($compat[$id]['score'] ?? -1);
            usort($ids, fn ($a, $b) => [$rank($b), -$position[$b]] <=> [$rank($a), -$position[$a]]);
        } else {
            rsort($ids); // newest members first
        }

        $pageIds = array_slice($ids, ($page - 1) * $perPage, $perPage);

        return new LengthAwarePaginator($this->cards($viewer, $pageIds, $compat), count($ids), $perPage, $page);
    }

    /**
     * The most recently active eligible candidates (at most CANDIDATE_CAP), most recent first.
     * Two steps, same result as one query: the ordered scan uses only profile conditions and
     * filters; role, restriction and block checks then run on each batch of ids. In one query
     * MySQL drove the plan from the member-role rows and sorted every member (docs/PERFORMANCE.md).
     *
     * @return list<int>
     */
    private function candidateIds(User $viewer, array $filters): array
    {
        $ids = [];
        $offset = 0;
        do {
            $batch = $this->applyFilters($this->pool($viewer), $filters)
                ->orderByDesc('u.last_login_at')->orderByDesc('u.id')->offset($offset)->limit($this->candidateCap)
                ->pluck('u.id')->map(fn ($id) => (int) $id)->all();
            if ($batch === []) {
                break;
            }
            $allowed = $this->withExclusions(DB::table('users as u')->whereIn('u.id', $batch), $viewer)
                ->pluck('u.id')->map(fn ($id) => (int) $id)->flip();
            foreach ($batch as $id) {
                if ($allowed->has($id)) {
                    $ids[] = $id;
                }
            }
            $offset += $this->candidateCap;
        } while (count($ids) < $this->candidateCap && count($batch) === $this->candidateCap);

        return array_slice($ids, 0, $this->candidateCap);
    }

    /**
     * Card data for the given candidates, in the given order.
     *
     * @param  list<int>  $userIds
     * @param  array<int, array{score: ?int, mandatory_ok: bool, factors: array}>  $compat
     * @return list<array<string, mixed>>
     */
    public function cards(User $viewer, array $userIds, array $compat): array
    {
        if ($userIds === []) {
            return [];
        }

        $profiles = MemberProfile::with(['user', 'city'])->whereIn('user_id', $userIds)->get()->keyBy('user_id');
        $photos = ProfilePhoto::whereIn('user_id', $userIds)->where('status', PhotoStatus::Approved->value)->get()->keyBy('user_id');
        $verified = DB::table('identity_verifications')->whereIn('user_id', $userIds)->where('status', 'verified')
            ->groupBy('user_id')->havingRaw('COUNT(*) = 2')->pluck('user_id')->map(fn ($id) => (int) $id)->flip();
        $favorites = DB::table('favorites')->where('user_id', $viewer->id)->whereIn('target_id', $userIds)->pluck('target_id')->map(fn ($id) => (int) $id)->flip();
        $viewerVerified = $this->identity->isFullyVerified($viewer);
        $accepted = DB::table('introduction_requests')->where('status', 'accepted')
            ->where(fn ($q) => $q->where('sender_id', $viewer->id)->orWhere('recipient_id', $viewer->id))
            ->get(['sender_id', 'recipient_id'])
            ->map(fn ($r) => (int) ((int) $r->sender_id === $viewer->id ? $r->recipient_id : $r->sender_id))->flip();
        $showExplanations = (bool) setting('matching.show_explanations');

        $cards = [];
        foreach ($userIds as $id) {
            $profile = $profiles[$id] ?? null;
            if ($profile === null) {
                continue;
            }
            $photo = $photos[$id] ?? null;
            $photoVisible = $photo !== null && match ($profile->photo_visibility) {
                PhotoVisibility::VerifiedMembers => $viewerVerified,
                PhotoVisibility::AfterIntroduction => $accepted->has($id),
                PhotoVisibility::Hidden => false,
            };

            $cards[] = [
                'profile' => $profile,
                'photo' => $photoVisible ? $photo : null,
                'has_hidden_photo' => $photo !== null && ! $photoVisible,
                'verified' => $verified->has($id),
                'favorite' => $favorites->has($id),
                'compat' => $showExplanations && isset($compat[$id]) ? $this->compatibility->presentation($compat[$id]) : null,
                'assessment' => $showExplanations && ($compat[$id]['assessment']['status'] ?? null) === 'complete'
                    ? CompatibilityScorer::bandLabel(CompatibilityScorer::band($compat[$id]['assessment']['score'])) : null,
            ];
        }

        return $cards;
    }

    /** @return Collection<int, ProfileAttribute> */
    public function filterableAttributes()
    {
        return ProfileAttribute::active()->where('is_filterable', true)->where('visible_to_members', true)
            ->whereIn('type', ['select', 'boolean'])->get();
    }

    private function applyFilters(Builder $q, array $f): Builder
    {
        $int = fn ($k) => isset($f[$k]) && is_numeric($f[$k]) ? (int) $f[$k] : null;

        if (($min = $int('age_min')) !== null) {
            $q->where('mp.birth_date', '<=', now()->subYears($min)->toDateString());
        }
        if (($max = $int('age_max')) !== null) {
            $q->where('mp.birth_date', '>', now()->subYears($max + 1)->toDateString());
        }
        if (($p = $int('province_id')) !== null) {
            $q->where('mp.province_id', $p);
        }
        if (($c = $int('city_id')) !== null) {
            $q->where('mp.city_id', $c);
        }
        if (! empty($f['education']) && is_array($f['education'])) {
            $q->whereIn('mp.education', array_map('strval', $f['education']));
        }
        if (! empty($f['marital_status']) && is_array($f['marital_status'])) {
            $q->whereIn('mp.marital_status', array_map('strval', $f['marital_status']));
        }
        if (($hMin = $int('height_min')) !== null) {
            $q->where('mp.height_cm', '>=', $hMin);
        }
        if (($hMax = $int('height_max')) !== null) {
            $q->where('mp.height_cm', '<=', $hMax);
        }
        if (! empty($f['verified_only'])) {
            $q->whereIn('u.id', fn ($s) => $s->select('user_id')->from('identity_verifications')->where('status', 'verified')->groupBy('user_id')->havingRaw('COUNT(*) = 2'));
        }
        if (! empty($f['with_photo'])) {
            $q->whereExists(fn ($s) => $s->select(DB::raw(1))->from('profile_photos as ph')->whereColumn('ph.user_id', 'u.id')->where('ph.status', 'approved'));
        }

        $allowed = $this->filterableAttributes()->keyBy('key');
        foreach ((array) ($f['attr'] ?? []) as $key => $value) {
            $attribute = $allowed[$key] ?? null;
            if ($attribute === null || $value === '' || $value === null) {
                continue;
            }
            $json = json_encode($attribute->type->value === 'boolean' ? (bool) $value : (string) $value);
            $q->whereExists(function ($s) use ($attribute, $json) {
                $s->select(DB::raw(1))->from('profile_attribute_values as pav')
                    ->whereColumn('pav.user_id', 'u.id')->where('pav.profile_attribute_id', $attribute->id);
                DB::getDriverName() === 'mysql'
                    ? $s->whereRaw('pav.value = CAST(? AS JSON)', [$json])
                    : $s->where('pav.value', $json);
            });
        }

        return $q;
    }
}
