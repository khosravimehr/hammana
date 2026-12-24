<?php

namespace App\Modules\Membership\Enums;

/** Where credits came from; kept separate as the spec requires (trial, paid, referral, admin). */
enum LotKind: string
{
    case Trial = 'trial';
    case Transfer = 'transfer';
    case Paid = 'paid';
    case Referral = 'referral';
    case Admin = 'admin';
    case Refund = 'refund';   // a refund whose original lot had already expired

    public function label(): string
    {
        return match ($this) {
            self::Trial => 'اعتبار دوره آزمایشی',
            self::Transfer => 'اعتبار دریافتی از عضو دیگر',
            self::Paid => 'اعتبار خریداری‌شده',
            self::Referral => 'پاداش معرفی دوستان',
            self::Admin => 'اعتبار اهدایی پشتیبانی',
            self::Refund => 'اعتبار بازگشتی',
        };
    }
}
