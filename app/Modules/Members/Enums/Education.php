<?php

namespace App\Modules\Members\Enums;

enum Education: string
{
    case BelowDiploma = 'below_diploma';
    case Diploma = 'diploma';
    case Associate = 'associate';
    case Bachelor = 'bachelor';
    case Master = 'master';
    case Doctorate = 'doctorate';
    case Seminary = 'seminary';

    public function label(): string
    {
        return match ($this) {
            self::BelowDiploma => 'زیر دیپلم',
            self::Diploma => 'دیپلم',
            self::Associate => 'کاردانی',
            self::Bachelor => 'کارشناسی',
            self::Master => 'کارشناسی ارشد',
            self::Doctorate => 'دکتری',
            self::Seminary => 'تحصیلات حوزوی',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $c) => ['v' => $c->value, 'l' => $c->label()], self::cases()), 'l', 'v');
    }
}
