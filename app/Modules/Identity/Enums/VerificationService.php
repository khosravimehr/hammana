<?php

namespace App\Modules\Identity\Enums;

enum VerificationService: string
{
    /** National identity inquiry: national ID + birth date, registry names compared. */
    case A = 'A';
    /** Mobile ownership (Shahkar): the mobile belongs to the national ID's owner. */
    case B = 'B';

    public function label(): string
    {
        return match ($this) {
            self::A => 'استعلام هویت',
            self::B => 'تطبیق مالکیت شماره موبایل',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::A => 'کد ملی، تاریخ تولد و نام شما با اطلاعات ثبت احوال تطبیق داده می‌شود.',
            self::B => 'بررسی می‌شود که شماره موبایل حساب، به نام صاحب همین کد ملی ثبت شده باشد.',
        };
    }
}
