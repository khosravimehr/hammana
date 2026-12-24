<?php

namespace App\Modules\Accounts\Enums;

enum OtpPurpose: string
{
    case Registration = 'registration';
    case PasswordReset = 'password_reset';
    case FamilyJoin = 'family_join';
    case CreditTransfer = 'credit_transfer';
}
