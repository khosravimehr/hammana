<?php

namespace App\Modules\Questionnaires\Enums;

/**
 * How two facet values are compared (CompatibilityScorer):
 *   matrix     params: {cells: {"a|b": 0..1, "a|*": 0..1}, symmetric: bool, diagonal: 0..1, default: 0..1}
 *   ordinal    params: {tolerance: int, cells: {...}}  distance on option ordinals or numbers
 *   jaccard    shared values / all values (sets)
 *   rank       params: {top: int}  1 − normalised footrule distance of two orderings
 *   contains   left (accepted list or {min,max}) contains right value: 1 or 0
 *   sum_target params: {target: int}  1 − |a + b − target| / target
 */
enum MatchMethod: string
{
    case Matrix = 'matrix';
    case Ordinal = 'ordinal';
    case Jaccard = 'jaccard';
    case Rank = 'rank';
    case Contains = 'contains';
    case SumTarget = 'sum_target';

    public function label(): string
    {
        return match ($this) {
            self::Matrix => 'جدول هم‌خوانی گزینه‌ها',
            self::Ordinal => 'فاصله روی طیف',
            self::Jaccard => 'اشتراک مجموعه‌ها',
            self::Rank => 'شباهت ترتیب اولویت‌ها',
            self::Contains => 'قرار داشتن در انتظار طرف مقابل',
            self::SumTarget => 'جمع دو پاسخ نزدیک به هدف',
        };
    }
}
