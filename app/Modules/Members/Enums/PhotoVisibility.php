<?php

namespace App\Modules\Members\Enums;

/** Who may see a member's approved photo (owner and authorized staff always can). */
enum PhotoVisibility: string
{
    case VerifiedMembers = 'verified_members';
    case AfterIntroduction = 'after_introduction';
    case Hidden = 'hidden';

    public function label(): string
    {
        return match ($this) {
            self::VerifiedMembers => 'اعضای احراز هویت‌شده',
            self::AfterIntroduction => 'فقط پس از پذیرش درخواست آشنایی',
            self::Hidden => 'هیچ عضوی',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::VerifiedMembers => 'اعضایی که هر دو مرحله احراز هویت را کامل کرده‌اند عکس شما را می‌بینند.',
            self::AfterIntroduction => 'عکس فقط به کسی نمایش داده می‌شود که درخواست آشنایی میان شما پذیرفته شده باشد.',
            self::Hidden => 'عکس فقط برای شما و کارشناسان بررسی هم‌مانا نمایش داده می‌شود.',
        };
    }
}
