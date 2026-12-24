<?php

namespace App\Modules\Accounts\Enums;

enum UserStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Deactivated = 'deactivated';
    // Personal data erased after a deletion request (ARCHITECTURE §8.14); the row stays for ledgers.
    case Deleted = 'deleted';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'فعال',
            self::Suspended => 'تعلیق‌شده',
            self::Deactivated => 'غیرفعال',
            self::Deleted => 'حذف‌شده',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Suspended => 'danger',
            self::Deactivated, self::Deleted => 'neutral',
        };
    }
}
