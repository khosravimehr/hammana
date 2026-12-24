<?php

namespace App\Modules\Membership\Listeners;

use App\Models\User;
use App\Modules\Membership\Services\MembershipService;
use Illuminate\Auth\Events\Registered;

/** New members start the free trial: a membership period plus trial credits (once). */
class StartTrial
{
    public function __construct(private readonly MembershipService $memberships) {}

    public function handle(Registered $event): void
    {
        if ($event->user instanceof User) {
            $this->memberships->startTrial($event->user);
        }
    }
}
