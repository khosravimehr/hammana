<?php

namespace App\Modules\Counseling\Enums;

enum AppointmentStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار تأیید مرکز',
            self::Confirmed => 'تأییدشده',
            self::Rejected => 'ردشده',
            self::Cancelled => 'لغوشده',
            self::Completed => 'برگزارشده',
            self::NoShow => 'عدم حضور',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Confirmed, self::Completed => 'success',
            self::Pending => 'warning',
            self::Rejected, self::NoShow => 'danger',
            self::Cancelled => 'neutral',
        };
    }

    /** Holds the counselor's time. */
    public function isActive(): bool
    {
        return $this === self::Pending || $this === self::Confirmed;
    }
}
