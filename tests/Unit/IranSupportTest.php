<?php

namespace Tests\Unit;

use App\Support\Iran\Digits;
use App\Support\Iran\Mobile;
use App\Support\Iran\NationalId;
use App\Support\Iran\PersianText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IranSupportTest extends TestCase
{
    public static function mobiles(): array
    {
        return [
            'canonical' => ['09121234567', '09121234567'],
            'persian digits' => ['۰۹۱۲۱۲۳۴۵۶۷', '09121234567'],
            'arabic digits' => ['٠٩١٢١٢٣٤٥٦٧', '09121234567'],
            '+98' => ['+989121234567', '09121234567'],
            '0098' => ['00989121234567', '09121234567'],
            '98 prefix' => ['989121234567', '09121234567'],
            'without zero' => ['9121234567', '09121234567'],
            'spaces and dashes' => ['0912 123-4567', '09121234567'],
            'landline' => ['02112345678', null],
            'too short' => ['0912123456', null],
            'too long' => ['091212345678', null],
            'letters' => ['0912abc4567', null],
            'empty' => ['', null],
        ];
    }

    #[DataProvider('mobiles')]
    public function test_mobile_normalization(string $input, ?string $expected): void
    {
        $this->assertSame($expected, Mobile::normalize($input));
    }

    public function test_mobile_mask_hides_middle_digits(): void
    {
        $this->assertSame('0912***4567', Mobile::mask('09121234567'));
    }

    public function test_national_id_checksum(): void
    {
        $this->assertTrue(NationalId::isValid('0499370899'));
        $this->assertTrue(NationalId::isValid('۰۴۹۹۳۷۰۸۹۹'));
        $this->assertSame('0084575948', NationalId::normalize('84575948'));
        $this->assertFalse(NationalId::isValid('0499370898'));
        $this->assertFalse(NationalId::isValid('1111111111'));
        $this->assertFalse(NationalId::isValid('12345'));
        $this->assertSame('*******899', NationalId::mask('0499370899'));
    }

    public function test_digit_conversion_and_number_format(): void
    {
        $this->assertSame('0123456789', Digits::toLatin('۰۱۲۳۴۵۶۷۸۹'));
        $this->assertSame('۱۴۰۴', Digits::toPersian('1404'));
        $this->assertSame('۱٬۲۵۰٬۰۰۰', Digits::number(1250000));
    }

    public function test_persian_text_normalization(): void
    {
        $this->assertSame('علی کریمی', PersianText::normalize('  علي   كريمي '));
        $this->assertSame(PersianText::comparisonKey('محمدرضا'), PersianText::comparisonKey('محمد‌رضا'));
        $this->assertSame(PersianText::comparisonKey('آرش'), PersianText::comparisonKey('ارش'));
    }
}
