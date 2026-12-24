<?php

namespace App\Modules\Introductions\Listeners;

use App\Modules\Introductions\Services\IntroductionService;
use App\Modules\Members\Events\MemberBlocked;

class CloseIntroductionsOnBlock
{
    public function __construct(private readonly IntroductionService $introductions) {}

    public function handle(MemberBlocked $event): void
    {
        // The sender's credit is refunded unless the sender is the one who blocked.
        $this->introductions->closeActiveFor($event->blocker->id, 'مسدودسازی', $event->blockedUserId, causedBy: $event->blocker->id);
    }
}
