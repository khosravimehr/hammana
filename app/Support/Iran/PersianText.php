<?php

namespace App\Support\Iran;

final class PersianText
{
    /**
     * Normalises Persian text for storage and comparison: Arabic yeh/kaf to Persian,
     * digits to Latin, collapses whitespace, trims. ZWNJ (half-space) is preserved.
     */
    public static function normalize(?string $text): string
    {
        $text = str_replace(['ي', 'ى', 'ك', 'ة', "\u{200F}", "\u{200E}"], ['ی', 'ی', 'ک', 'ه', '', ''], (string) $text);
        $text = Digits::toLatin($text);

        return trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $text));
    }

    /** Comparison key for names: normalised, without spaces/half-spaces and diacritics. */
    public static function comparisonKey(?string $text): string
    {
        $text = self::normalize($text);
        $text = (string) preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $text); // harakat
        $text = str_replace(['آ', 'أ', 'إ'], 'ا', $text);

        return mb_strtolower((string) preg_replace('/[\s\x{200C}\-]/u', '', $text));
    }
}
