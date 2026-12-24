<?php

namespace App\Modules\Questionnaires\Models;

use App\Modules\Questionnaires\Enums\VersionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Identity of a questionnaire. Its content (questions, order, conditions) lives in
 * versions; members answer the published version. "is_active" means "offered to members".
 */
class Questionnaire extends Model
{
    public const KIND_BASIC = 'basic';

    public const KIND_ASSESSMENT = 'assessment';

    protected $fillable = ['key', 'kind', 'questionnaire_domain_id', 'current_version_id', 'title', 'description', 'estimated_minutes', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'bool', 'sort_order' => 'int', 'estimated_minutes' => 'int'];
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(QuestionnaireDomain::class, 'questionnaire_domain_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(QuestionnaireVersion::class)->orderByDesc('version');
    }

    /** The version members answer now. */
    public function publishedVersion(): HasOne
    {
        return $this->hasOne(QuestionnaireVersion::class)->where('status', VersionStatus::Published->value)->latestOfMany('version');
    }

    public function draftVersion(): HasOne
    {
        return $this->hasOne(QuestionnaireVersion::class)->where('status', VersionStatus::Draft->value)->latestOfMany('version');
    }

    public function isBasic(): bool
    {
        return $this->kind === self::KIND_BASIC;
    }

    /** Offered to members: active with a published version. */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('questionnaire_versions as v')
                ->whereColumn('v.questionnaire_id', 'questionnaires.id')->where('v.status', VersionStatus::Published->value))
            ->orderByRaw("CASE WHEN kind = 'basic' THEN 0 ELSE 1 END")->orderBy('sort_order')->orderBy('id');
    }
}
