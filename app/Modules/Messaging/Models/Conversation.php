<?php

namespace App\Modules\Messaging\Models;

use App\Models\User;
use App\Modules\Introductions\Models\IntroductionRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One conversation per accepted introduction; read-only once the introduction ends. */
class Conversation extends Model
{
    protected $fillable = ['introduction_request_id', 'user_a_id', 'user_b_id'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime', 'last_message_at' => 'datetime'];
    }

    public function introduction(): BelongsTo
    {
        return $this->belongsTo(IntroductionRequest::class, 'introduction_request_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function userA(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_a_id');
    }

    public function userB(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_b_id');
    }

    public function involves(int $userId): bool
    {
        return $this->user_a_id === $userId || $this->user_b_id === $userId;
    }

    public function otherId(int $userId): int
    {
        return $this->user_a_id === $userId ? $this->user_b_id : $this->user_a_id;
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }
}
