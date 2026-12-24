<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Identity\Enums\VerificationService;
use App\Modules\Identity\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Current verification state of one service for one member. Changed only by
 * IdentityVerificationService; every provider call is an attempt row.
 *
 * @property VerificationService $service
 * @property VerificationStatus $status
 */
class IdentityVerification extends Model
{
    protected $fillable = ['user_id', 'service', 'status'];

    protected $hidden = ['subject_hash'];

    protected $attributes = ['status' => 'unverified', 'attempts' => 0, 'auto_retries' => 0];

    protected function casts(): array
    {
        return [
            'service' => VerificationService::class,
            'status' => VerificationStatus::class,
            'attempts' => 'int',
            'auto_retries' => 'int',
            'checked_at' => 'datetime',
            'verified_at' => 'datetime',
            'next_retry_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function overrider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'overridden_by');
    }

    public function attemptLog(): HasMany
    {
        return $this->hasMany(IdentityVerificationAttempt::class)->latest('id');
    }

    public function awaitingReview(): bool
    {
        return $this->status === VerificationStatus::Pending && $this->result_code === 'manual_pending';
    }

    public function isVerified(): bool
    {
        return $this->status === VerificationStatus::Verified;
    }
}
