<?php

namespace App\Modules\Matching\Models;

use App\Modules\Matching\Enums\Comparison;
use App\Modules\Matching\Enums\RuleKind;
use Illuminate\Database\Eloquent\Model;

/**
 * A matching rule evaluated per direction: the viewer's value from left_source
 * (a preference such as "acceptable education" or an own trait) is compared with
 * the candidate's value from right_source.
 *
 * Sources: profile:{age|height_cm|education|marital_status|province_id|city_id},
 *          attribute:{profile attribute key}, question:{question key}.
 *
 * @property RuleKind $kind
 * @property Comparison $comparison
 */
class MatchingRule extends Model
{
    protected $fillable = ['name', 'kind', 'weight', 'comparison', 'left_source', 'right_source', 'tolerance', 'explanation', 'is_active'];

    protected function casts(): array
    {
        return [
            'kind' => RuleKind::class,
            'comparison' => Comparison::class,
            'weight' => 'int',
            'tolerance' => 'int',
            'is_active' => 'bool',
        ];
    }
}
