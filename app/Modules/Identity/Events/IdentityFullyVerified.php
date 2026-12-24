<?php

namespace App\Modules\Identity\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/** Both identity services are verified for the member. */
class IdentityFullyVerified
{
    use Dispatchable;

    public function __construct(public readonly User $user) {}
}
