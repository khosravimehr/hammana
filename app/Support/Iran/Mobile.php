<?php

namespace App\Support\Iran;

/**
 * Iranian mobile numbers. Canonical form: 09xxxxxxxxx (11 digits).
 * Accepts +989…, 00989…, 989…, 9…, 09… with Persian/Arabic digits, spaces and dashes.
 */
final class Mobile
{
    public static function normalize(?string $input): ?string
    {
        $digits = preg_replace('/[\s\-\(\)\.]/u', '', Digits::toLatin(trim((string) $input)));

        if ($digits === null || $digits === '') {
            return null;
        }

        $digits = match (true) {
            str_starts_with($digits, '+98') => '0'.substr($digits, 3),
            str_starts_with($digits, '0098') => '0'.substr($digits, 4),
            str_starts_with($digits, '98') && strlen($digits) === 12 => '0'.substr($digits, 2),
            str_starts_with($digits, '9') && strlen($digits) === 10 => '0'.$digits,
            default => $digits,
        };

        return preg_match('/^09\d{9}$/', $digits) === 1 ? $digits : null;
    }

    public static function isValid(?string $input): bool
    {
        return self::normalize($input) !== null;
    }

    /** 0912***4567 */
    public static function mask(?string $mobile): string
    {
        $mobile = (string) $mobile;

        return strlen($mobile) === 11 ? substr($mobile, 0, 4).'***'.substr($mobile, 7) : '***';
    }

    /** Display form: ۰۹۱۲ ۳۴۵ ۶۷۸۹ (LTR digits are wrapped by the caller with dir="ltr"). */
    public static function format(?string $mobile): string
    {
        $mobile = (string) $mobile;

        return strlen($mobile) === 11
            ? Digits::toPersian(substr($mobile, 0, 4).' '.substr($mobile, 4, 3).' '.substr($mobile, 7))
            : Digits::toPersian($mobile);
    }
}
