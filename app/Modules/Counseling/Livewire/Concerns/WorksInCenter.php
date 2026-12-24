<?php

namespace App\Modules\Counseling\Livewire\Concerns;

use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Services\CenterAccess;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;

/**
 * Center-panel components. A center user always works on their own center (resolved from the
 * account on every request, never from input). The same components serve admins on
 * /admin/counseling/…: then the center comes from the route and counseling.manage is required.
 */
trait WorksInCenter
{
    #[Locked]
    public bool $adminMode = false;

    #[Locked]
    public ?int $adminCenterId = null;

    /** 'any' (incl. reception staff), 'manage' or 'team' — overridden per component. */
    protected function centerLevel(): string
    {
        return 'manage';
    }

    protected function enterAdminMode(int $centerId): void
    {
        abort_unless(Auth::user()->can('counseling.manage'), 403);
        $this->adminMode = true;
        $this->adminCenterId = $centerId;
    }

    public function bootWorksInCenter(): void
    {
        // Re-checked on every Livewire request (route middleware does not run on /livewire/update).
        if ($this->adminMode) {
            abort_unless(Auth::user()?->can('counseling.manage'), 403);
        }
    }

    protected function center(): CounselingCenter
    {
        if ($this->adminMode) {
            return CounselingCenter::with('city')->findOrFail($this->adminCenterId);
        }

        try {
            return app(CenterAccess::class)->require(Auth::user(), $this->centerLevel())->center;
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            abort(403);
        }
    }

    protected function panelLayout(): string
    {
        return $this->adminMode ? 'components.layouts.admin' : 'components.layouts.app';
    }

    /** Where a center user or an admin goes for a named center page. */
    protected function panelRoute(string $centerRoute, string $adminRoute, array $params = []): string
    {
        return $this->adminMode ? route($adminRoute, $params) : route($centerRoute, array_diff_key($params, ['center' => 1]));
    }
}
