<?php

namespace App\Modules\Questionnaires\Enums;

/**
 * Stored facet value formats:
 *   single, select, scenario → option value (string)   multiple → list of option values
 *   boolean → bool                                      number, scale → int
 *   date → "Y-m-d" (Gregorian; entered in Jalali)       text, longtext → string
 *   range → {"min": int, "max": int}                    ranking → ordered list of option values
 * An "expectation" facet holds the accepted values: a list for option types, {min,max} for numbers.
 */
enum QuestionType: string
{
    case Single = 'single';
    case Select = 'select';
    case Scenario = 'scenario';
    case Multiple = 'multiple';
    case Boolean = 'boolean';
    case Scale = 'scale';
    case Number = 'number';
    case Range = 'range';
    case Date = 'date';
    case Ranking = 'ranking';
    case Text = 'text';
    case LongText = 'longtext';

    public function label(): string
    {
        return match ($this) {
            self::Single => 'تک‌انتخابی',
            self::Select => 'انتخاب از فهرست (کشویی)',
            self::Scenario => 'موقعیت فرضی (تک‌انتخابی)',
            self::Multiple => 'چندانتخابی',
            self::Boolean => 'بله / خیر',
            self::Scale => 'طیف امتیازی',
            self::Number => 'عددی',
            self::Range => 'بازه (از… تا…)',
            self::Date => 'تاریخ',
            self::Ranking => 'مرتب‌سازی اولویت‌ها',
            self::Text => 'متن کوتاه',
            self::LongText => 'متن بلند',
        };
    }

    public function hasOptions(): bool
    {
        return in_array($this, [self::Single, self::Select, self::Scenario, self::Multiple, self::Ranking], true);
    }

    /** One option value per answer. */
    public function isChoice(): bool
    {
        return in_array($this, [self::Single, self::Select, self::Scenario], true);
    }

    public function hasBounds(): bool
    {
        return in_array($this, [self::Number, self::Range, self::Scale], true);
    }

    public function isNumeric(): bool
    {
        return in_array($this, [self::Number, self::Scale], true);
    }

    /** Free text is never scored (no validated interpretation exists). */
    public function isFreeText(): bool
    {
        return $this === self::Text || $this === self::LongText;
    }
}
