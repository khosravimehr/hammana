<?php

namespace App\Modules\Identity\Enums;

enum VerificationStatus: string
{
    case Unverified = 'unverified';
    case Pending = 'pending';
    case Verified = 'verified';
    case Failed = 'failed';   // definitive provider answer: data does not match
    case Error = 'error';     // temporary provider problem: retried, never a rejection

    public function label(): string
    {
        return match ($this) {
            self::Unverified => 'انجام نشده',
            self::Pending => 'در حال بررسی',
            self::Verified => 'تأییدشده',
            self::Failed => 'عدم تطابق',
            self::Error => 'خطای موقت سرویس',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Verified => 'success',
            self::Pending, self::Error => 'warning',
            self::Failed => 'danger',
            self::Unverified => 'neutral',
        };
    }
}
