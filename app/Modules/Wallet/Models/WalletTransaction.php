<?php

namespace App\Modules\Wallet\Models;

use App\Models\User;
use App\Modules\Wallet\Enums\WalletTxType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Immutable money ledger row (MySQL triggers block UPDATE and DELETE). @property WalletTxType $type */
class WalletTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['wallet_id', 'type', 'amount', 'balance_after', 'reference_type', 'reference_id', 'idempotency_key', 'actor_id', 'note'];

    protected function casts(): array
    {
        return ['type' => WalletTxType::class, 'amount' => 'int', 'balance_after' => 'int'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Wallet transactions are immutable.'));
        static::deleting(fn () => throw new LogicException('Wallet transactions are immutable.'));
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
