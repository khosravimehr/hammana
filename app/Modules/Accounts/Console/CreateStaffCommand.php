<?php

namespace App\Modules\Accounts\Console;

use App\Models\User;
use App\Modules\Accounts\Rules\IranianMobile;
use App\Support\Audit\AuditLogger;
use App\Support\Iran\Mobile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Creates a staff account (staff never register publicly), e.g. the first super admin:
 *   php artisan zaryab:create-staff --role=super_admin
 */
class CreateStaffCommand extends Command
{
    protected $signature = 'zaryab:create-staff
        {--role=super_admin : support_operator | moderator | administrator | super_admin}
        {--mobile=} {--first-name=} {--last-name=}';

    protected $description = 'Create a staff account with a role';

    public function handle(AuditLogger $audit): int
    {
        $role = (string) $this->option('role');

        if (! in_array($role, config('zaryab-permissions.staff_roles'), true)) {
            $this->error('Role must be one of: '.implode(', ', config('zaryab-permissions.staff_roles')));

            return self::FAILURE;
        }

        $data = [
            'mobile' => $this->option('mobile') ?: $this->ask('Mobile (09xxxxxxxxx)'),
            'first_name' => $this->option('first-name') ?: $this->ask('First name (Persian)'),
            'last_name' => $this->option('last-name') ?: $this->ask('Last name (Persian)'),
            'password' => $this->secret('Password (min 8, letters and numbers)'),
        ];
        $data['mobile'] = Mobile::normalize($data['mobile']) ?? $data['mobile'];

        $validator = Validator::make($data, [
            'mobile' => ['required', new IranianMobile, Rule::unique('users', 'mobile')],
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:80'],
            'password' => ['required', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($data, $role, $audit) {
            $user = new User($data);
            $user->forceFill(['mobile_verified_at' => now(), 'password_changed_at' => now()])->save();
            $user->assignRole($role);
            $audit->log('staff.created', $user, ['role' => $role, 'via' => 'console']);

            return $user;
        });

        $this->info("Staff account #{$user->id} created with role {$role}.");

        return self::SUCCESS;
    }
}
