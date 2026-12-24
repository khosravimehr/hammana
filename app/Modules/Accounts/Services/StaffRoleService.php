<?php

namespace App\Modules\Accounts\Services;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Assigns staff roles. Member, counselor and center-manager roles are managed by
 * their own workflows (registration, counseling module), never from this screen.
 */
class StaffRoleService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<string>  $roles  desired staff roles (subset of zaryab-permissions.staff_roles)
     *
     * @throws AuthorizationException
     */
    public function syncStaffRoles(User $target, array $roles, User $actor): void
    {
        if (! $actor->can('roles.assign')) {
            throw new AuthorizationException;
        }

        $staffRoles = config('zaryab-permissions.staff_roles');
        $roles = array_values(array_unique($roles));

        if (array_diff($roles, $staffRoles) !== []) {
            throw new InvalidArgumentException('Only staff roles can be assigned here.');
        }

        $before = $target->getRoleNames()->intersect($staffRoles)->values()->all();
        sort($roles);
        sort($before);

        if ($before === $roles) {
            return;
        }

        if ($target->is($actor) && in_array('super_admin', $before, true) && ! in_array('super_admin', $roles, true)) {
            throw new InvalidArgumentException('You cannot remove your own super admin role.');
        }

        DB::transaction(function () use ($target, $roles, $before, $actor) {
            if (in_array('super_admin', $before, true) && ! in_array('super_admin', $roles, true)) {
                $remaining = User::role('super_admin')->whereKeyNot($target->id)->lockForUpdate()->count();
                if ($remaining === 0) {
                    throw new InvalidArgumentException('At least one super admin must remain.');
                }
            }

            foreach (array_diff($before, $roles) as $role) {
                $target->removeRole($role);
            }
            foreach (array_diff($roles, $before) as $role) {
                $target->assignRole($role);
            }

            $this->audit->log('roles.updated', $target, ['before' => $before, 'after' => $roles], $actor);
        });
    }
}
