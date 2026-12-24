<?php

namespace App\Support\Iran;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Morilog\Jalali\CalendarUtils;
use Morilog\Jalali\Jalalian;

final class Jalali
{
    /** Formats a date in the Jalali calendar with Persian digits. */
    public static function format(?DateTimeInterface $date, string $format = 'Y/m/d'): string
    {
        if ($date === null) {
            return '—';
        }

        $date = CarbonImmutable::instance($date)->setTimezone(config('app.timezone'));

        return Digits::toPersian(Jalalian::fromDateTime($date)->format($format));
    }

    public static function dateTime(?DateTimeInterface $date): string
    {
        return self::format($date, 'Y/m/d - H:i');
    }

    /** "۳ روز پیش" style relative text. */
    public static function ago(?DateTimeInterface $date): string
    {
        if ($date === null) {
            return '—';
        }

        return Digits::toPersian(CarbonImmutable::instance($date)->locale('fa')->diffForHumans());
    }

    /**
     * Parses a Jalali date "1375/04/21" (Persian or Latin digits, / or - separators)
     * to a Gregorian date. Returns null when invalid.
     */
    public static function parseDate(?string $value): ?CarbonImmutable
    {
        $value = Digits::toLatin(trim((string) $value));

        if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $value, $m) !== 1) {
            return null;
        }

        [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];

        if (! CalendarUtils::checkDate($y, $mo, $d)) {
            return null;
        }

        [$gy, $gm, $gd] = CalendarUtils::toGregorian($y, $mo, $d);

        return CarbonImmutable::create($gy, $gm, $gd, 0, 0, 0, config('app.timezone'));
    }

    /** Gregorian date → "1375/04/21" with Latin digits (for form inputs). */
    public static function toInput(?DateTimeInterface $date): string
    {
        return $date === null ? '' : Jalalian::fromDateTime($date)->format('Y/m/d');
    }
}
