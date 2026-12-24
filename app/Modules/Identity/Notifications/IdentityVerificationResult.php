<?php

namespace App\Modules\Identity\Notifications;

use App\Modules\Identity\Enums\VerificationService;
use App\Modules\Identity\Enums\VerificationStatus;
use Illuminate\Notifications\Notification;

/** In-app notice when a verification reaches a final state. Contains no identity data. */
class IdentityVerificationResult extends Notification
{
    public function __construct(
        public readonly VerificationService $service,
        public readonly VerificationStatus $status,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $message = $this->status === VerificationStatus::Verified
            ? "مرحله «{$this->service->label()}» با موفقیت تأیید شد."
            : "مرحله «{$this->service->label()}» تأیید نشد. برای جزئیات به صفحه احراز هویت سر بزنید.";

        return [
            'kind' => 'identity',
            'service' => $this->service->value,
            'status' => $this->status->value,
            'message' => $message,
            'url' => route('identity'),
        ];
    }
}
