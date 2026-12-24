<?php

namespace App\Modules\Counseling\Support;

/** Fixed option lists for center and counselor profiles (stored as keys, shown in Persian). */
final class CounselingCatalog
{
    public const CENTER_TYPES = [
        'clinic' => 'مرکز مشاوره و خدمات روان‌شناختی',
        'family' => 'مرکز مشاوره خانواده',
        'office' => 'دفتر مشاوره',
        'university' => 'مرکز مشاوره دانشگاهی',
        'other' => 'سایر',
    ];

    public const SPECIALTIES = [
        'pre_marriage' => 'مشاوره پیش از ازدواج',
        'couples' => 'زوج‌درمانی',
        'family' => 'خانواده',
        'individual' => 'مشاوره فردی',
        'youth' => 'نوجوان و جوان',
        'sexual_health' => 'سلامت جنسی',
        'divorce' => 'طلاق و جدایی',
        'parenting' => 'فرزندپروری',
    ];

    public const DEGREES = [
        'bachelor' => 'کارشناسی',
        'master' => 'کارشناسی ارشد',
        'phd' => 'دکتری',
        'specialist' => 'متخصص (پزشکی)',
    ];

    public const LANGUAGES = [
        'fa' => 'فارسی',
        'az' => 'ترکی آذری',
        'ku' => 'کردی',
        'ar' => 'عربی',
        'en' => 'انگلیسی',
    ];

    /** Online meeting providers. Only `link` (a fixed meeting room link) is built in. */
    public const ONLINE_PROVIDERS = [
        'link' => 'پیوند ثابت جلسه (اسکای‌روم، گوگل میت و…)',
    ];

    /** @param  list<string>|null  $keys */
    public static function labels(?array $keys, array $catalog): array
    {
        return array_values(array_filter(array_map(fn ($k) => $catalog[$k] ?? null, $keys ?? [])));
    }
}
