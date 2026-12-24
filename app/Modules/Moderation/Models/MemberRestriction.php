<?php

namespace App\Modules\Moderation\Models;

use App\Models\User;
use App\Modules\Moderation\Enums\RestrictionType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Switches off one feature for a member, until ends_at or until lifted.
 * Expiry needs no job: "active" is evaluated at query time.
 *
 * @property RestrictionType $type
 */
class MemberRestriction extends Model
{
    protected $fillable = ['user_id', 'report_id', 'type', 'reason', 'ends_at', 'created_by'];

    protected function casts(): array
    {
        return [
            'type' => RestrictionType::class,
            'ends_at' => 'datetime',
            'lifted_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('lifted_at')->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function isActive(): bool
    {
        return $this->lifted_at === null && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lifter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lifted_by');
    }
}
