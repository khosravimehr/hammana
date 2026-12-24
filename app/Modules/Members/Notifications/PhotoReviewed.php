<?php

namespace App\Modules\Members\Notifications;

use Illuminate\Notifications\Notification;

class PhotoReviewed extends Notification
{
    public function __construct(public readonly bool $approved, public readonly ?string $reason = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'photo',
            'approved' => $this->approved,
            'message' => $this->approved
                ? 'عکس پروفایل شما تأیید شد و طبق تنظیمات حریم خصوصی‌تان نمایش داده می‌شود.'
                : 'عکس پروفایل شما تأیید نشد: '.$this->reason,
            'url' => route('profile.edit', ['step' => 4]),
        ];
    }
}
