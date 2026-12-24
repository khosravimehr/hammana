<?php

namespace App\Modules\Questionnaires\Models;

use App\Modules\Questionnaires\Enums\MatchMethod;
use App\Modules\Questionnaires\Enums\MatchStrategy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How two members' answers to a question compare (CompatibilityScorer). Frozen with its question version. */
class QuestionMatchRule extends Model
{
    protected $fillable = ['question_version_id', 'strategy', 'method', 'left_facet', 'right_facet', 'right_question_key', 'params', 'combine', 'share'];

    protected function casts(): array
    {
        return ['strategy' => MatchStrategy::class, 'method' => MatchMethod::class, 'params' => 'array', 'share' => 'float'];
    }

    protected static function booted(): void
    {
        $guard = fn (self $r) => FrozenGuard::assertQuestionVersionEditable($r->question_version_id);
        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    public function questionVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class);
    }
}
