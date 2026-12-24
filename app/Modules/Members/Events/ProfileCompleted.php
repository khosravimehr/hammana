<?php

namespace App\Modules\Members\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class ProfileCompleted
{
    use Dispatchable;

    public function __construct(public readonly User $user) {}
}
