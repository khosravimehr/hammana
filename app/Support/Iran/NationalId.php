<?php

namespace App\Support\Iran;

/** Iranian national ID (کد ملی): 10 digits with a mod-11 check digit. */
final class NationalId
{
    public static function normalize(?string $input): ?string
    {
        $digits = preg_replace('/\D/', '', Digits::toLatin((string) $input));

        if ($digits === null || $digits === '' || strlen($digits) > 10 || strlen($digits) < 8) {
            return null;
        }

        $digits = str_pad($digits, 10, '0', STR_PAD_LEFT);

        return self::checksumValid($digits) ? $digits : null;
    }

    public static function isValid(?string $input): bool
    {
        return self::normalize($input) !== null;
    }

    /** ******1234 style mask; never show more than the last 3 digits. */
    public static function mask(?string $nationalId): string
    {
        $nationalId = (string) $nationalId;

        return strlen($nationalId) === 10 ? '*******'.substr($nationalId, 7) : '**********';
    }

    private static function checksumValid(string $id): bool
    {
        if (preg_match('/^(\d)\1{9}$/', $id) === 1) {
            return false; // 0000000000, 1111111111, … are structurally valid but not issued
        }

        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += (int) $id[$i] * (10 - $i);
        }
        $remainder = $sum % 11;
        $check = (int) $id[9];

        return $remainder < 2 ? $check === $remainder : $check === 11 - $remainder;
    }
}
