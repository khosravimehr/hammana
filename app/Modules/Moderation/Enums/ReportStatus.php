<?php

namespace App\Modules\Moderation\Enums;

enum ReportStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';    // action was taken
    case Dismissed = 'dismissed';  // no violation found

    public function label(): string
    {
        return match ($this) {
            self::Open => 'در انتظار رسیدگی',
            self::Resolved => 'رسیدگی شد',
            self::Dismissed => 'رد شد',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Resolved => 'success',
            self::Dismissed => 'neutral',
        };
    }
}
