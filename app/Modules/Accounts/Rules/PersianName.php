<?php

namespace App\Modules\Accounts\Rules;

use App\Support\Iran\PersianText;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Persian letters, spaces and half-spaces only (names are matched against identity records). */
class PersianName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = PersianText::normalize((string) $value);

        if (mb_strlen($value) < 2 || preg_match('/^[\x{0621}-\x{064A}\x{067E}\x{0686}\x{0698}\x{06A9}\x{06AF}\x{06CC}\x{0622}\x{200C} ]+$/u', $value) !== 1) {
            $fail('لطفاً :attribute را با حروف فارسی وارد کنید.');
        }
    }
}
