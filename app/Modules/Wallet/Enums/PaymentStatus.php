<?php

namespace App\Modules\Wallet\Enums;

enum PaymentStatus: string
{
    case Created = 'created';
    case Redirected = 'redirected';
    case Paid = 'paid';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function isFinal(): bool
    {
        return in_array($this, [self::Paid, self::Failed, self::Cancelled, self::Expired], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Created, self::Redirected => 'در انتظار پرداخت',
            self::Paid => 'موفق',
            self::Failed => 'ناموفق',
            self::Cancelled => 'لغو شده',
            self::Expired => 'منقضی',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Paid => 'success',
            self::Failed => 'danger',
            self::Created, self::Redirected => 'warning',
            default => 'neutral',
        };
    }
}
