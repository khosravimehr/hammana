<?php

namespace App\Modules\Introductions\Models;

use App\Models\User;
use App\Modules\Introductions\Enums\IntroductionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Immutable transition log (MySQL triggers block UPDATE and DELETE). */
class IntroductionStateHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['introduction_request_id', 'from_status', 'to_status', 'actor_id', 'reason'];

    protected function casts(): array
    {
        return ['from_status' => IntroductionStatus::class, 'to_status' => IntroductionStatus::class];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Introduction history is immutable.'));
        static::deleting(fn () => throw new LogicException('Introduction history is immutable.'));
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
