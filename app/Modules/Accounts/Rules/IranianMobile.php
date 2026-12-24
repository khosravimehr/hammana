<?php

namespace App\Modules\Accounts\Rules;

use App\Support\Iran\Mobile;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class IranianMobile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Mobile::isValid($value)) {
            $fail('شماره موبایل معتبر نیست. نمونه درست: ۰۹۱۲۳۴۵۶۷۸۹');
        }
    }
}
