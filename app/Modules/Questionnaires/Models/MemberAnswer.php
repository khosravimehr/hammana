<?php

namespace App\Modules\Questionnaires\Models;

use App\Modules\Questionnaires\Enums\Facet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's current answer to a question: all facets in one encrypted payload
 * ({self, preference, expectation, importance, flexibility, confidence, undecided, declined,
 * explanation}). Every change is copied to member_answer_history first (AnswerStore).
 */
class MemberAnswer extends Model
{
    protected $fillable = ['user_id', 'question_id', 'question_version_id', 'payload', 'revision', 'needs_reconfirmation', 'shared', 'answered_at'];

    protected function casts(): array
    {
        return [
            'payload' => 'encrypted:array', 'revision' => 'int', 'needs_reconfirmation' => 'bool',
            'shared' => 'bool', 'answered_at' => 'datetime',
        ];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function questionVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class);
    }

    public function facet(Facet|string $facet): mixed
    {
        return ($this->payload ?? [])[$facet instanceof Facet ? $facet->value : $facet] ?? null;
    }

    /** The value older readers and the profile show (primary facet of the question version). */
    public function primaryValue(): mixed
    {
        return $this->facet($this->questionVersion?->primary_facet ?? 'self');
    }

    /** Answered with an actual value, rather than "undecided" or "prefer not to answer". */
    public function hasValue(): bool
    {
        $payload = $this->payload ?? [];
        foreach (Facet::VALUE_FACETS as $facet) {
            if (filled($payload[$facet] ?? null)) {
                return true;
            }
        }

        return false;
    }
}
