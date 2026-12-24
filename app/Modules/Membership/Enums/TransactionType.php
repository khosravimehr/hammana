<?php

namespace App\Modules\Membership\Enums;

enum TransactionType: string
{
    case Grant = 'grant';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case Debit = 'debit';
    case Refund = 'refund';
    case Expire = 'expire';
    case Adjust = 'adjust';   // manual deduction by staff

    public function label(): string
    {
        return match ($this) {
            self::Grant => 'دریافت اعتبار',
            self::TransferOut => 'انتقال اعتبار به عضو دیگر',
            self::TransferIn => 'دریافت اعتبار از عضو دیگر',
            self::Debit => 'مصرف',
            self::Refund => 'بازگشت اعتبار',
            self::Expire => 'انقضا',
            self::Adjust => 'اصلاح دستی',
        };
    }
}
