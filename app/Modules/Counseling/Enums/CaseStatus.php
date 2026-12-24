<?php

namespace App\Modules\Counseling\Enums;

enum CaseStatus: string
{
    case AwaitingConsent = 'awaiting_consent';   // referred by staff; the member has not consented yet
    case Requested = 'requested';
    case Accepted = 'accepted';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Declined = 'declined';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingConsent => 'در انتظار رضایت شما',
            self::Requested => 'در انتظار بررسی مرکز',
            self::Accepted => 'پذیرفته شد',
            self::InProgress => 'در حال مشاوره',
            self::Completed => 'پایان یافته',
            self::Declined => 'پذیرفته نشد',
            self::Cancelled => 'لغو شده',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Accepted, self::InProgress => 'success',
            self::AwaitingConsent, self::Requested => 'warning',
            self::Declined => 'danger',
            default => 'neutral',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Requested, self::Accepted, self::InProgress], true);
    }
}
