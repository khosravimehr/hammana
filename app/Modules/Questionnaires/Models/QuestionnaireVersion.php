<?php

namespace App\Modules\Questionnaires\Models;

use App\Modules\Questionnaires\Enums\VersionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * A questionnaire's content at one point in time. Drafts are editable; published and
 * archived versions are frozen so historical answers and results keep their meaning.
 */
class QuestionnaireVersion extends Model
{
    protected $fillable = ['questionnaire_id', 'version', 'status', 'change_summary', 'content_hash', 'created_by', 'published_by', 'published_at', 'archived_at'];

    protected function casts(): array
    {
        return ['status' => VersionStatus::class, 'version' => 'int', 'published_at' => 'datetime', 'archived_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $version) {
            $original = VersionStatus::from((string) $version->getRawOriginal('status'));
            if ($original === VersionStatus::Draft) {
                return;
            }
            // Only the published → archived transition may touch a frozen version.
            $allowed = ['status', 'archived_at', 'updated_at'];
            if (array_diff(array_keys($version->getDirty()), $allowed) !== [] || $version->status === VersionStatus::Draft) {
                throw new LogicException('Published questionnaire versions are immutable.');
            }
        });
        static::deleting(function (self $version) {
            if ($version->getRawOriginal('status') !== VersionStatus::Draft->value) {
                throw new LogicException('Published questionnaire versions cannot be deleted.');
            }
        });
    }

    public function questionnaire(): BelongsTo
    {
        return $this->belongsTo(Questionnaire::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuestionnaireVersionItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function conditions(): HasMany
    {
        return $this->hasMany(QuestionCondition::class);
    }

    public function isDraft(): bool
    {
        return $this->status === VersionStatus::Draft;
    }
}
