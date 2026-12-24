<?php

namespace App\Modules\Members\Livewire;

use App\Modules\Matching\Services\CompatibilityService;
use App\Modules\Matching\Services\DiscoveryService;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Services\RelationshipService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('علاقه‌مندی‌ها و مسدودها')]
class Favorites extends Component
{
    #[Url(except: 'favorites')]
    public string $tab = 'favorites';

    public function toggleFavorite(string $publicId, RelationshipService $relationships): void
    {
        $id = MemberProfile::where('public_id', $publicId)->value('user_id');
        if ($id) {
            $relationships->toggleFavorite(Auth::user(), (int) $id);
        }
    }

    public function unblock(string $publicId, RelationshipService $relationships): void
    {
        $id = MemberProfile::where('public_id', $publicId)->value('user_id');
        if ($id) {
            $relationships->unblock(Auth::user(), (int) $id);
            session()->now('status', 'مسدودسازی برداشته شد.');
        }
    }

    public function render(RelationshipService $relationships, DiscoveryService $discovery, CompatibilityService $compatibility)
    {
        $viewer = Auth::user();
        $cards = [];
        $unavailable = 0;

        if ($this->tab === 'favorites') {
            $ids = $relationships->favoriteIds($viewer);
            $visible = $discovery->browseBlocker($viewer) === null && $ids !== []
                ? $discovery->eligible($viewer)->whereIn('u.id', $ids)->pluck('u.id')->map(fn ($id) => (int) $id)->all()
                : [];
            $compat = $compatibility->forCandidates($viewer, $visible);
            $visible = array_values(array_filter($ids, fn ($id) => in_array($id, $visible, true) && ($compat[$id]['mandatory_ok'] ?? false)));
            $cards = $discovery->cards($viewer, $visible, $compat);
            $unavailable = count($ids) - count($visible);
        }

        $blocked = $this->tab === 'blocked'
            ? MemberProfile::with('user')->whereIn('user_id', $relationships->blockedIds($viewer))->get()
            : collect();

        return view('members.favorites', ['cards' => $cards, 'unavailable' => $unavailable, 'blocked' => $blocked]);
    }
}
