<?php

namespace App\Modules\Questionnaires\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberQuestionnaireProgress extends Model
{
    protected $table = 'member_questionnaire_progress';

    protected $fillable = [
        'user_id', 'questionnaire_version_id', 'status', 'visible_count', 'answered_count', 'required_count',
        'required_answered', 'skipped_count', 'last_question_key', 'started_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'visible_count' => 'int', 'answered_count' => 'int', 'required_count' => 'int', 'required_answered' => 'int',
            'skipped_count' => 'int', 'started_at' => 'datetime', 'completed_at' => 'datetime',
        ];
    }

    public function questionnaireVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionnaireVersion::class);
    }

    public function percent(): int
    {
        return $this->visible_count > 0 ? (int) floor(100 * $this->answered_count / $this->visible_count) : 0;
    }
}
