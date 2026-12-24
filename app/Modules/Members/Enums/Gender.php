<?php

namespace App\Modules\Members\Enums;

enum Gender: string
{
    case Male = 'male';
    case Female = 'female';

    public function label(): string
    {
        return match ($this) {
            self::Male => 'مرد',
            self::Female => 'زن',
        };
    }

    public function opposite(): self
    {
        return $this === self::Male ? self::Female : self::Male;
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $c) => ['v' => $c->value, 'l' => $c->label()], self::cases()), 'l', 'v');
    }
}
