<?php

namespace App\Modules\Questionnaires\Enums;

enum Sensitivity: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';      // consent per domain before answering; never a hard constraint by default

    public function label(): string
    {
        return match ($this) {
            self::Low => 'عادی',
            self::Medium => 'متوسط',
            self::High => 'حساس',
        };
    }
}
