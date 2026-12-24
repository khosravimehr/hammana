<?php

namespace App\Modules\Introductions\Notifications;

use Illuminate\Notifications\Notification;

/** In-app notices about introduction requests. Contains only the other member's first name. */
class IntroductionNotice extends Notification
{
    public function __construct(
        public readonly string $kind,
        public readonly string $otherName,
        public readonly int $requestId,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        [$message, $tab] = match ($this->kind) {
            'received' => ["{$this->otherName} برای شما درخواست آشنایی فرستاده است.", 'incoming'],
            'accepted' => ["{$this->otherName} درخواست آشنایی را پذیرفت. آشنایی شما آغاز شد.", 'accepted'],
            'rejected' => ["درخواست آشنایی شما به {$this->otherName} پذیرفته نشد.", 'rejected'],
            'expired' => ["درخواست شما به {$this->otherName} بی‌پاسخ ماند و منقضی شد. اعتبار آن به حساب شما برگشت.", 'expired'],
            default => ["آشنایی شما با {$this->otherName} پایان یافت.", 'ended'],
        };

        return ['kind' => 'introduction', 'event' => $this->kind, 'request_id' => $this->requestId, 'message' => $message, 'url' => route('requests', ['tab' => $tab])];
    }
}
