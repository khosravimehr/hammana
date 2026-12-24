<?php

namespace App\Support\Iran;

final class Digits
{
    private const PERSIAN = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

    private const ARABIC = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

    private const LATIN = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    /** Converts Persian and Arabic-Indic digits to ASCII digits. */
    public static function toLatin(?string $value): string
    {
        return str_replace([...self::PERSIAN, ...self::ARABIC], [...self::LATIN, ...self::LATIN], (string) $value);
    }

    /** Converts ASCII digits to Persian digits (for display only). */
    public static function toPersian(string|int|float|null $value): string
    {
        return str_replace(self::LATIN, self::PERSIAN, (string) $value);
    }

    /** Groups thousands with the Persian separator and converts to Persian digits. */
    public static function number(int|float|null $value, int $decimals = 0): string
    {
        return self::toPersian(number_format((float) $value, $decimals, '٫', '٬'));
    }
}
