<?php

namespace App\Modules\Accounts\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class AccountSuspended
{
    use Dispatchable;

    public function __construct(public readonly User $user, public readonly User $actor) {}
}
