<?php

namespace App\Modules\Members\Enums;

enum PhotoStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Replaced = 'replaced';   // an approved photo superseded by a newer approved one
    case Removed = 'removed';     // deleted by the member

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار بررسی',
            self::Approved => 'تأییدشده',
            self::Rejected => 'ردشده',
            self::Replaced => 'جایگزین‌شده',
            self::Removed => 'حذف‌شده',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
            default => 'neutral',
        };
    }
}
