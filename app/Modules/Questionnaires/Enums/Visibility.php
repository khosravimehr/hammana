<?php

namespace App\Modules\Questionnaires\Enums;

/** Who may ever see the actual answer (scoring always uses it). */
enum Visibility: string
{
    case Private = 'private';       // never shown to anyone, not even as a theme
    case Summary = 'summary';       // may appear only as a topic in compatibility explanations
    case Shareable = 'shareable';   // the owner may share it with an accepted introduction
    case Public = 'public';         // shown on the member's profile to other members

    public function label(): string
    {
        return match ($this) {
            self::Private => 'خصوصی (فقط برای محاسبه)',
            self::Summary => 'فقط در خلاصهٔ هم‌خوانی',
            self::Shareable => 'قابل اشتراک با آشنایی پذیرفته‌شده',
            self::Public => 'نمایش در پروفایل',
        };
    }
}
