<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Identity\Enums\VerificationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Append-only log of provider calls (a MySQL trigger also blocks UPDATE). */
class IdentityVerificationAttempt extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'identity_verification_id', 'user_id', 'service', 'trigger', 'outcome',
        'result_code', 'provider', 'provider_reference', 'duration_ms', 'actor_id',
    ];

    protected function casts(): array
    {
        return ['service' => VerificationService::class, 'duration_ms' => 'int'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Identity attempts are append-only.'));
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function triggerLabel(): string
    {
        return ['member' => 'عضو', 'auto_retry' => 'تلاش خودکار', 'admin' => 'کارشناس', 'admin_direct' => 'استعلام مستقیم مدیر'][$this->trigger] ?? $this->trigger;
    }
}
