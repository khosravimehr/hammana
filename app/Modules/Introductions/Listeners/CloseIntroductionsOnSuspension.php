<?php

namespace App\Modules\Introductions\Listeners;

use App\Modules\Accounts\Events\AccountSuspended;
use App\Modules\Introductions\Services\IntroductionService;

class CloseIntroductionsOnSuspension
{
    public function __construct(private readonly IntroductionService $introductions) {}

    public function handle(AccountSuspended $event): void
    {
        $this->introductions->closeActiveFor($event->user->id, 'تعلیق حساب یکی از طرفین', causedBy: $event->user->id);
    }
}
