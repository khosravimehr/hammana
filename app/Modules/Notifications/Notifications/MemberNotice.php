<?php

namespace App\Modules\Notifications\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Generic in-app notice: a Persian message and an optional link. Used by modules that
 * need no custom rendering (payments, membership, referrals, messages, counseling).
 */
class MemberNotice extends Notification
{
    public function __construct(
        public readonly string $kind,
        public readonly string $message,
        public readonly ?string $url = null,
        public readonly array $meta = [],
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind, 'message' => $this->message, 'url' => $this->url, ...$this->meta];
    }
}
