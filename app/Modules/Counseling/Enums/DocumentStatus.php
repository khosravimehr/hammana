<?php

namespace App\Modules\Counseling\Enums;

enum DocumentStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار بررسی',
            self::Accepted => 'پذیرفته‌شده',
            self::Rejected => 'نیازمند بارگذاری دوباره',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'brand',
            self::Accepted => 'success',
            self::Rejected => 'danger',
        };
    }
}
