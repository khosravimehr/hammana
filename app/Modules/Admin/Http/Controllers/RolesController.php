<?php

namespace App\Modules\Admin\Http\Controllers;

use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class RolesController
{
    public function __invoke(): View
    {
        $roles = Role::with('permissions')->withCount('users')->get()->keyBy('name');

        return view('admin.roles', [
            'roleLabels' => config('zaryab-permissions.roles'),
            'groups' => config('zaryab-permissions.permissions'),
            'roles' => $roles,
        ]);
    }
}
