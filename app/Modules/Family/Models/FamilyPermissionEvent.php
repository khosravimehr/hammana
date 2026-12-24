<?php

namespace App\Modules\Family\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Append-only consent and permission history. */
class FamilyPermissionEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['family_participant_id', 'event', 'permissions', 'actor_id'];

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Family permission history is immutable.'));
        static::deleting(fn () => throw new LogicException('Family permission history is immutable.'));
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function label(): string
    {
        return ['invited' => 'دعوت', 'accepted' => 'پذیرش دعوت', 'permissions_changed' => 'تغییر دسترسی‌ها', 'revoked' => 'لغو دسترسی'][$this->event] ?? $this->event;
    }
}
