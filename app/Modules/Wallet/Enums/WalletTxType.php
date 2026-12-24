<?php

namespace App\Modules\Wallet\Enums;

enum WalletTxType: string
{
    case Deposit = 'deposit';
    case Purchase = 'purchase';
    case Refund = 'refund';
    case Withdrawal = 'withdrawal';
    case Adjust = 'adjust';

    public function label(): string
    {
        return match ($this) {
            self::Deposit => 'واریز از درگاه',
            self::Purchase => 'خرید بسته عضویت',
            self::Refund => 'بازپرداخت',
            self::Withdrawal => 'برداشت به حساب بانکی',
            self::Adjust => 'اصلاح دستی',
        };
    }
}
