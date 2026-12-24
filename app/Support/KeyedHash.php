<?php

namespace App\Support;

use RuntimeException;

/**
 * HMAC-SHA256 with the stable ZARYAB_HASH_KEY. Used for duplicate detection of
 * sensitive values (national ID, recipients in the SMS log) and for OTP codes,
 * so the plain values never need to be stored or searched.
 */
final class KeyedHash
{
    public static function make(string $purpose, string $value): string
    {
        $key = (string) config('zaryab.hash_key');

        if ($key === '') {
            throw new RuntimeException('ZARYAB_HASH_KEY is not configured.');
        }

        return hash_hmac('sha256', $purpose.'|'.$value, $key);
    }

    public static function equals(string $knownHash, string $purpose, string $value): bool
    {
        return hash_equals($knownHash, self::make($purpose, $value));
    }
}
