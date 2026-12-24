<?php

namespace App\Modules\Accounts\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** The member deactivated their account or asked for it to be deleted. */
class AccountDeactivated
{
    use Dispatchable;

    public function __construct(public readonly User $user) {}
}
