<?php

namespace App\Modules\Matching\Enums;

/**
 * How the viewer side (left) is compared with the candidate side (right).
 * Each comparison returns a score 0..1, or null when either side has no data.
 */
enum Comparison: string
{
    case Equal = 'equal';       // same value (or same set)
    case Overlap = 'overlap';   // two sets share values (Jaccard)
    case InSet = 'in_set';      // candidate's value is among the viewer's accepted values
    case InRange = 'in_range';  // candidate's number lies in the viewer's {min, max}
    case Near = 'near';         // numbers close to each other, within a tolerance

    public function label(): string
    {
        return match ($this) {
            self::Equal => 'یکسان بودن',
            self::Overlap => 'اشتراک داشتن (چندانتخابی)',
            self::InSet => 'قرار داشتن در گزینه‌های پذیرفتنی',
            self::InRange => 'قرار داشتن در بازه',
            self::Near => 'نزدیک بودن عددها',
        };
    }

    public function help(): string
    {
        return match ($this) {
            self::Equal => 'مثلاً پاسخ هر دو به «تمایل به فرزند» یکی باشد.',
            self::Overlap => 'مثلاً علایق دو نفر دست‌کم یک مورد مشترک داشته باشد.',
            self::InSet => 'سمت عضو: پرسش چندانتخابی «پذیرفتنی‌ها»؛ سمت مقابل: مقدار تکی (مثل تحصیلات).',
            self::InRange => 'سمت عضو: پرسش بازه‌ای (مثل سن مطلوب)؛ سمت مقابل: عدد (مثل سن).',
            self::Near => 'هرچه فاصله کمتر، امتیاز بیشتر؛ فاصله بیش از «تحمل» یعنی ناهمخوان.',
        };
    }
}
