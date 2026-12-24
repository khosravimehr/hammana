<?php

namespace App\Modules\Matching\Models;

use App\Modules\Questionnaires\Models\QuestionnaireDomain;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompatibilityDomainResult extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'compatibility_calculation_id', 'questionnaire_domain_id', 'status', 'score', 'band', 'coverage_pct', 'comparable_count',
        'missing_count', 'similar_count', 'complementary_count', 'discuss_count',
    ];

    protected function casts(): array
    {
        return ['score' => 'int', 'coverage_pct' => 'int', 'comparable_count' => 'int', 'missing_count' => 'int'];
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(QuestionnaireDomain::class, 'questionnaire_domain_id');
    }
}
