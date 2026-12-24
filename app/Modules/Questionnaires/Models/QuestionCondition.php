<?php

namespace App\Modules\Questionnaires\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Shows a question only when an earlier answer meets the condition (groups are OR-ed, rows in a group AND-ed). */
class QuestionCondition extends Model
{
    public const OPERATORS = [
        'eq' => 'برابر باشد با', 'in' => 'یکی از این‌ها باشد', 'not_in' => 'هیچ‌کدام از این‌ها نباشد',
        'gte' => 'بزرگ‌تر یا مساوی', 'lte' => 'کوچک‌تر یا مساوی', 'answered' => 'پاسخ داده شده باشد', 'not_answered' => 'پاسخ داده نشده باشد',
    ];

    protected $fillable = ['questionnaire_version_id', 'question_version_id', 'group_no', 'depends_on_question_key', 'facet', 'operator', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json', 'group_no' => 'int'];
    }

    protected static function booted(): void
    {
        $guard = fn (self $c) => FrozenGuard::assertDraft($c->questionnaire_version_id);
        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    public function questionVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class);
    }
}
