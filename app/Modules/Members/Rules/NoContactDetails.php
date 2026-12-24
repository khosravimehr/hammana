<?php

namespace App\Modules\Members\Rules;

use App\Support\Iran\Digits;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Free-text profile fields must not carry contact details: members exchange
 * contacts only after an accepted introduction, inside the platform.
 */
class NoContactDetails implements ValidationRule
{
    private const PATTERNS = [
        '/\d{8,}/',                                                          // phone numbers (after removing separators)
        '/[^\s@]+@[^\s@]+\.[a-z]{2,}/i',                                     // e-mail
        '/(https?:\/\/|www\.)/i',                                            // links
        '/\b[a-z0-9-]+\.(com|ir|net|org|me|io|info|app)\b/i',                // bare domains
        '/(^|[\s(،,])@[a-z0-9_.]{3,}/i',                                     // @handles
        '/(t\.me|wa\.me|instagram\.com|telegram\.me)/i',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $text = Digits::toLatin((string) $value);
        $compact = (string) preg_replace('/(?<=\d)[\s\-.()]+(?=\d)/', '', $text);

        foreach (self::PATTERNS as $i => $pattern) {
            if (preg_match($pattern, $i === 0 ? $compact : $text) === 1) {
                $fail('برای حفظ امنیت اعضا، شماره تماس، ایمیل، لینک یا شناسه شبکه‌های اجتماعی در :attribute مجاز نیست.');

                return;
            }
        }
    }
}
