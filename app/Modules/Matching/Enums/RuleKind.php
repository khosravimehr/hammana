<?php

namespace App\Modules\Matching\Enums;

enum RuleKind: string
{
    /** A hard condition: when it fails in either direction the pair is not shown in discovery. */
    case Mandatory = 'mandatory';
    /** A preference that adds to the compatibility score according to its weight. */
    case Weighted = 'weighted';

    public function label(): string
    {
        return $this === self::Mandatory ? 'شرط الزامی' : 'ترجیح وزن‌دار';
    }
}
