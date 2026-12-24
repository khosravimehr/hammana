<?php

namespace App\Modules\Questionnaires\Enums;

enum MatchStrategy: string
{
    case Similarity = 'similarity';
    case Complementarity = 'complementarity';
    case Constraint = 'constraint';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Similarity => 'شباهت',
            self::Complementarity => 'مکمل بودن',
            self::Constraint => 'شرط و انتظار',
            self::None => 'بدون محاسبه',
        };
    }
}
