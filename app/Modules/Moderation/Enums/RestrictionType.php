<?php

namespace App\Modules\Moderation\Enums;

/** What a moderation restriction switches off for a member (ARCHITECTURE §8.58). */
enum RestrictionType: string
{
    case Introductions = 'introductions';
    case Messaging = 'messaging';
    case Hidden = 'hidden';

    public function label(): string
    {
        return match ($this) {
            self::Introductions => 'ارسال و پذیرش درخواست آشنایی',
            self::Messaging => 'ارسال پیام در گفت‌وگوها',
            self::Hidden => 'نمایش در فهرست و پروفایل برای دیگر اعضا',
        };
    }

    /** How the member is told about it. */
    public function memberText(): string
    {
        return match ($this) {
            self::Introductions => 'فعلاً نمی‌توانید درخواست آشنایی بفرستید یا بپذیرید.',
            self::Messaging => 'فعلاً نمی‌توانید در گفت‌وگوها پیام بفرستید.',
            self::Hidden => 'پروفایل شما فعلاً به اعضای دیگر نمایش داده نمی‌شود.',
        };
    }
}
