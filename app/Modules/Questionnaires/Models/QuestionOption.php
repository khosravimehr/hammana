<?php

namespace App\Modules\Questionnaires\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionOption extends Model
{
    protected $fillable = ['question_id', 'question_version_id', 'value', 'label', 'description', 'ordinal', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'bool', 'sort_order' => 'int', 'ordinal' => 'int'];
    }

    protected static function booted(): void
    {
        $guard = fn (self $o) => FrozenGuard::assertQuestionVersionEditable($o->question_version_id);
        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    public function questionVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class);
    }
}
