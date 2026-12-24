<?php

namespace App\Modules\Questionnaires\Enums;

/** The separate concepts a question may collect (docs/COMPATIBILITY-DESIGN.md §4). */
enum Facet: string
{
    case Self = 'self';
    case Preference = 'preference';
    case Expectation = 'expectation';
    case Importance = 'importance';
    case Flexibility = 'flexibility';
    case Confidence = 'confidence';
    case Undecided = 'undecided';
    case Declined = 'declined';
    case Explanation = 'explanation';

    /** Facets that hold an answer value (the others describe it). */
    public const VALUE_FACETS = ['self', 'preference', 'expectation'];

    public function label(): string
    {
        return match ($this) {
            self::Self => 'وضعیت یا رفتار خود عضو',
            self::Preference => 'ترجیح برای زندگی مشترک',
            self::Expectation => 'انتظار از همسر آینده',
            self::Importance => 'اهمیت موضوع',
            self::Flexibility => 'انعطاف و آمادگی برای کنار آمدن',
            self::Confidence => 'اطمینان از پاسخ',
            self::Undecided => 'امکان «هنوز تصمیم نگرفته‌ام»',
            self::Declined => 'امکان «ترجیح می‌دهم پاسخ ندهم»',
            self::Explanation => 'توضیح اختیاری',
        };
    }

    /** Default member-facing prompt for the facet. */
    public function prompt(): string
    {
        return match ($this) {
            self::Self => 'دربارهٔ خودتان',
            self::Preference => 'ترجیح شما برای زندگی مشترک',
            self::Expectation => 'چه حالت‌هایی برای همسر آینده‌تان پذیرفتنی است؟',
            self::Importance => 'این موضوع چقدر برایتان مهم است؟',
            self::Flexibility => 'اگر همسرتان نظر دیگری داشت، چقدر حاضرید کنار بیایید؟',
            self::Confidence => 'چقدر از این پاسخ مطمئنید؟',
            self::Undecided => 'هنوز تصمیم نگرفته‌ام',
            self::Declined => 'ترجیح می‌دهم پاسخ ندهم',
            self::Explanation => 'اگر توضیحی دارید (اختیاری)',
        };
    }

    public function isValue(): bool
    {
        return in_array($this->value, self::VALUE_FACETS, true);
    }

    /** @return array<int, string> */
    public static function importanceLevels(bool $withDealBreaker): array
    {
        $levels = [1 => 'کم‌اهمیت', 2 => 'مهم', 3 => 'خیلی مهم'];

        return $withDealBreaker ? $levels + [4 => 'غیرقابل‌مذاکره'] : $levels;
    }

    /** @return array<int, string> */
    public static function flexibilityLevels(): array
    {
        return [0 => 'انعطاف ندارم', 1 => 'تا حدی', 2 => 'زیاد'];
    }

    /** @return array<int, string> */
    public static function confidenceLevels(): array
    {
        return [1 => 'مطمئن نیستم', 2 => 'تا حدی', 3 => 'مطمئنم'];
    }
}
