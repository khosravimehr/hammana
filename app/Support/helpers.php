<?php

use App\Support\Iran\Digits;
use App\Support\Iran\Jalali;
use App\Support\Iran\Mobile;
use App\Support\Settings\Settings;

/** Render existing platform copy under the current name without rewriting stored versions. */
function branded_text(string $text): string
{
    return preg_replace('/(?<![\p{L}\p{N}_@.\/])zaryab(?![\p{L}\p{N}_@\/]|\.[a-z])/iu', 'hammana',
        str_replace(['زریاب', 'زرياب'], 'هم‌مانا', $text)) ?? $text;
}

if (! function_exists('setting')) {
    /** Reads a typed business setting (config/zaryab-settings.php + system_settings). */
    function setting(string $key): mixed
    {
        return app(Settings::class)->get($key);
    }
}

if (! function_exists('fa_num')) {
    /** Persian digits; numbers get thousands separators. */
    function fa_num(string|int|float|null $value): string
    {
        return is_int($value) || is_float($value) ? Digits::number($value) : Digits::toPersian($value);
    }
}

// Named fa_date because morilog/jalali already defines a global jdate().
if (! function_exists('fa_date')) {
    /** Jalali date with Persian digits. */
    function fa_date(?DateTimeInterface $date, string $format = 'Y/m/d'): string
    {
        return Jalali::format($date, $format);
    }
}

if (! function_exists('mask_mobile')) {
    function mask_mobile(?string $mobile): string
    {
        return Digits::toPersian(Mobile::mask($mobile));
    }
}

if (! function_exists('fa_money')) {
    /** Rials (stored) → "۱۲۰٬۰۰۰ تومان" (displayed). */
    function fa_money(int|string|null $rial): string
    {
        return Digits::number(intdiv((int) $rial, 10)).' تومان';
    }
}
