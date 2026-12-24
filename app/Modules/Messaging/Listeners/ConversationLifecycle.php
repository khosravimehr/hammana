<?php

namespace App\Modules\Messaging\Listeners;

use App\Modules\Introductions\Events\IntroductionAccepted;
use App\Modules\Introductions\Events\IntroductionEnded;
use App\Modules\Messaging\Services\MessagingService;
use Illuminate\Events\Dispatcher;

class ConversationLifecycle
{
    public function __construct(private readonly MessagingService $messaging) {}

    public function onAccepted(IntroductionAccepted $event): void
    {
        $this->messaging->open($event->request);
    }

    public function onEnded(IntroductionEnded $event): void
    {
        $this->messaging->close($event->request);
    }

    public function subscribe(Dispatcher $events): array
    {
        return [IntroductionAccepted::class => 'onAccepted', IntroductionEnded::class => 'onEnded'];
    }
}
