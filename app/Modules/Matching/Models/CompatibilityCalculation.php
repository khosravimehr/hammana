<?php

namespace App\Modules\Matching\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * A stored pair result with the exact versions it was computed under. Never edited:
 * a newer computation supersedes it (superseded_at) and it stays as history.
 */
class CompatibilityCalculation extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_low_id', 'user_high_id', 'scoring_version', 'ruleset_hash', 'inputs_signature', 'status', 'overall_score',
        'overall_band', 'confidence', 'coverage_pct', 'comparable_count', 'missing_count', 'computed_at', 'superseded_at',
    ];

    protected function casts(): array
    {
        return ['overall_score' => 'int', 'coverage_pct' => 'int', 'comparable_count' => 'int', 'missing_count' => 'int', 'computed_at' => 'datetime', 'superseded_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $c) {
            if (array_diff(array_keys($c->getDirty()), ['superseded_at']) !== []) {
                throw new LogicException('Compatibility calculations are immutable.');
            }
        });
    }

    public function domains(): HasMany
    {
        return $this->hasMany(CompatibilityDomainResult::class);
    }

    public function explanations(): HasMany
    {
        return $this->hasMany(CompatibilityExplanation::class);
    }

    public function dealBreakers(): HasMany
    {
        return $this->hasMany(DealBreakerResult::class);
    }
}
