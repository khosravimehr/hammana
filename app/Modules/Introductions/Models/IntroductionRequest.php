<?php

namespace App\Modules\Introductions\Models;

use App\Models\User;
use App\Modules\Introductions\Enums\IntroductionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Changed only by IntroductionService (state machine + ledger in one transaction).
 *
 * @property IntroductionStatus $status
 */
class IntroductionRequest extends Model
{
    protected $fillable = ['sender_id', 'recipient_id', 'expires_at'];

    protected $attributes = ['status' => 'pending', 'mutual' => false];

    protected function casts(): array
    {
        return [
            'status' => IntroductionStatus::class,
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
            'ended_at' => 'datetime',
            'mutual' => 'bool',
        ];
    }

    public static function pairKey(int $a, int $b): string
    {
        return min($a, $b).':'.max($a, $b);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(IntroductionStateHistory::class)->orderBy('id');
    }

    public function otherParty(int $userId): int
    {
        return $this->sender_id === $userId ? $this->recipient_id : $this->sender_id;
    }

    public function involves(int $userId): bool
    {
        return $this->sender_id === $userId || $this->recipient_id === $userId;
    }
}
