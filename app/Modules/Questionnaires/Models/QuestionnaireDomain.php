<?php

namespace App\Modules\Questionnaires\Models;

use App\Modules\Questionnaires\Enums\Sensitivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One of the compatibility domains (e.g. finance, children); weights and thresholds are versioned through the ruleset hash. */
class QuestionnaireDomain extends Model
{
    protected $fillable = [
        'key', 'title', 'description', 'purpose_text', 'weight', 'hard_constraints_allowed', 'default_sensitivity',
        'min_coverage_pct', 'min_comparable', 'sort_order', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'weight' => 'float', 'hard_constraints_allowed' => 'bool', 'default_sensitivity' => Sensitivity::class,
            'min_coverage_pct' => 'int', 'min_comparable' => 'int', 'sort_order' => 'int', 'is_active' => 'bool',
        ];
    }

    public function subdomains(): HasMany
    {
        return $this->hasMany(QuestionnaireSubdomain::class)->orderBy('sort_order')->orderBy('id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    public function questionnaires(): HasMany
    {
        return $this->hasMany(Questionnaire::class);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    public function isSensitive(): bool
    {
        return $this->default_sensitivity === Sensitivity::High;
    }
}
