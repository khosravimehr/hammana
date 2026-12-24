<?php

namespace App\Modules\Counseling\Enums;

enum CaseTopic: string
{
    case PreMarriage = 'pre_marriage';
    case Compatibility = 'compatibility';
    case Family = 'family';
    case Personal = 'personal';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::PreMarriage => 'مشاوره پیش از ازدواج',
            self::Compatibility => 'بررسی هم‌خوانی با فرد معرفی‌شده',
            self::Family => 'مسائل خانوادگی',
            self::Personal => 'رشد فردی و آمادگی برای ازدواج',
            self::Other => 'سایر موارد',
        };
    }
}
