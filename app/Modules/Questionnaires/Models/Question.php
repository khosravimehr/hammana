<?php

namespace App\Modules\Questionnaires\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stable identity of a question (its key never changes). The wording, type, options and
 * matching rules live in immutable versions; the columns kept here (text, type, …) mirror
 * the current version for listings and older readers.
 */
class Question extends Model
{
    protected $fillable = [
        'questionnaire_domain_id', 'questionnaire_subdomain_id', 'current_version_id', 'questionnaire_category_id',
        'key', 'text', 'help_text', 'type', 'min', 'max', 'unit',
        'is_required', 'is_active', 'affects_matching', 'is_public', 'sort_order', 'version',
    ];

    protected function casts(): array
    {
        return [
            'min' => 'int', 'max' => 'int', 'is_required' => 'bool', 'is_active' => 'bool',
            'affects_matching' => 'bool', 'is_public' => 'bool', 'sort_order' => 'int', 'version' => 'int',
        ];
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(QuestionnaireDomain::class, 'questionnaire_domain_id');
    }

    public function subdomain(): BelongsTo
    {
        return $this->belongsTo(QuestionnaireSubdomain::class, 'questionnaire_subdomain_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(QuestionVersion::class)->orderByDesc('version');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'current_version_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(MemberAnswer::class);
    }
}
