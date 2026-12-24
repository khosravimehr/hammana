<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Idempotent: syncs roles and permissions with config/zaryab-permissions.php.
 * Safe to run on every deploy. Permissions removed from the catalog are deleted.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $catalog = collect(config('zaryab-permissions.permissions'))->flatMap(fn ($group) => array_keys($group))->values();

        foreach ($catalog as $name) {
            Permission::findOrCreate($name, 'web');
        }
        Permission::where('guard_name', 'web')->whereNotIn('name', $catalog)->delete();

        foreach (config('zaryab-permissions.role_permissions') as $roleName => $rules) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->syncPermissions($this->expandRules($rules, $catalog->all()));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Expands "*" (all) and "!name" (exclude) rules.
     *
     * @param  list<string>  $rules
     * @param  list<string>  $catalog
     * @return list<string>
     */
    private function expandRules(array $rules, array $catalog): array
    {
        $granted = in_array('*', $rules, true) ? $catalog : [];

        foreach ($rules as $rule) {
            if ($rule === '*') {
                continue;
            }
            if (str_starts_with($rule, '!')) {
                $granted = array_diff($granted, [substr($rule, 1)]);
            } else {
                $granted[] = $rule;
            }
        }

        return array_values(array_unique(array_intersect($granted, $catalog)));
    }
}
