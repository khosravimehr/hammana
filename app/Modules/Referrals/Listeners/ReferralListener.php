<?php

namespace App\Modules\Referrals\Listeners;

use App\Modules\Identity\Events\IdentityFullyVerified;
use App\Modules\Members\Events\ProfileCompleted;
use App\Modules\Referrals\Services\ReferralService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Events\Dispatcher;

class ReferralListener
{
    public function __construct(private readonly ReferralService $referrals) {}

    public function onRegistered(Registered $event): void
    {
        $this->referrals->attribute($event->user);
    }

    public function onProgress(ProfileCompleted|IdentityFullyVerified $event): void
    {
        $this->referrals->evaluate($event->user);
    }

    public function subscribe(Dispatcher $events): array
    {
        return [
            Registered::class => 'onRegistered',
            ProfileCompleted::class => 'onProgress',
            IdentityFullyVerified::class => 'onProgress',
        ];
    }
}
