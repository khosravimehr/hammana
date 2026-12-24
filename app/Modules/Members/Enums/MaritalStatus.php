<?php

namespace App\Modules\Members\Enums;

enum MaritalStatus: string
{
    case Single = 'single';
    case Divorced = 'divorced';
    case Widowed = 'widowed';

    public function label(): string
    {
        return match ($this) {
            self::Single => 'هرگز ازدواج نکرده',
            self::Divorced => 'متارکه',
            self::Widowed => 'همسر فوت‌شده',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $c) => ['v' => $c->value, 'l' => $c->label()], self::cases()), 'l', 'v');
    }
}
