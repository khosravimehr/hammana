<?php

namespace App\Modules\Questionnaires\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionnaireVersionItem extends Model
{
    protected $fillable = ['questionnaire_version_id', 'question_version_id', 'questionnaire_subdomain_id', 'sort_order', 'required_override'];

    protected function casts(): array
    {
        return ['sort_order' => 'int', 'required_override' => 'bool'];
    }

    protected static function booted(): void
    {
        $guard = function (self $item) {
            FrozenGuard::assertDraft($item->questionnaire_version_id);
        };
        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    public function questionnaireVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionnaireVersion::class);
    }

    public function questionVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class);
    }

    public function subdomain(): BelongsTo
    {
        return $this->belongsTo(QuestionnaireSubdomain::class, 'questionnaire_subdomain_id');
    }

    public function isRequired(): bool
    {
        return $this->required_override ?? $this->questionVersion->is_required;
    }
}
