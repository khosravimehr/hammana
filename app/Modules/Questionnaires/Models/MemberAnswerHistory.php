<?php

namespace App\Modules\Questionnaires\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Previous answer revisions (append-only; a MySQL trigger blocks updates). */
class MemberAnswerHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'member_answer_history';

    protected $fillable = ['member_answer_id', 'user_id', 'question_id', 'question_version_id', 'revision', 'payload', 'answered_at', 'replaced_at', 'source'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'revision' => 'int', 'answered_at' => 'datetime', 'replaced_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Answer history is append-only.'));
    }
}
