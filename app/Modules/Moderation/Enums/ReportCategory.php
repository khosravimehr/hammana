<?php

namespace App\Modules\Moderation\Enums;

enum ReportCategory: string
{
    case FakeProfile = 'fake_profile';
    case Inappropriate = 'inappropriate';
    case Harassment = 'harassment';
    case Scam = 'scam';
    case NotSingle = 'not_single';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::FakeProfile => 'پروفایل جعلی یا اطلاعات نادرست',
            self::Inappropriate => 'محتوا یا عکس نامناسب',
            self::Harassment => 'مزاحمت یا رفتار توهین‌آمیز',
            self::Scam => 'درخواست پول یا کلاهبرداری',
            self::NotSingle => 'متأهل است یا قصد ازدواج ندارد',
            self::Other => 'سایر موارد',
        };
    }
}
