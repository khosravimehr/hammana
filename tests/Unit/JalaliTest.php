<?php

namespace Tests\Unit;

use App\Support\Iran\Jalali;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class JalaliTest extends TestCase
{
    public function test_formats_gregorian_dates_in_jalali_with_persian_digits(): void
    {
        $this->assertSame('۱۴۰۵/۰۹/۱۱', Jalali::format(CarbonImmutable::parse('2026-12-02 10:00', 'Asia/Tehran')));
        $this->assertSame('۱۴۰۳/۰۱/۰۱', Jalali::format(CarbonImmutable::parse('2024-03-20 12:00', 'Asia/Tehran')));
        $this->assertSame('—', Jalali::format(null));
    }

    public function test_parses_jalali_input(): void
    {
        $this->assertSame('1996-07-11', Jalali::parseDate('1375/04/21')?->toDateString());
        $this->assertSame('1996-07-11', Jalali::parseDate('۱۳۷۵-۰۴-۲۱')?->toDateString());
        $this->assertNull(Jalali::parseDate('1375/13/01'));
        $this->assertNotNull(Jalali::parseDate('1375/12/30')); // 1375 is a leap year
        $this->assertNull(Jalali::parseDate('1376/12/30'));    // 1376 is not
        $this->assertNull(Jalali::parseDate('not a date'));
        $this->assertSame('1375/04/21', Jalali::toInput(CarbonImmutable::parse('1996-07-11')));
    }
}
