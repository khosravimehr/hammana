<?php

namespace App\Modules\Membership\Models;

use App\Models\User;
use App\Modules\Membership\Enums\TransactionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Immutable ledger row (a MySQL trigger also blocks UPDATE and DELETE).
 *
 * @property TransactionType $type
 */
class CreditTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'credit_account_id', 'credit_lot_id', 'type', 'amount', 'balance_after',
        'reference_type', 'reference_id', 'idempotency_key', 'actor_id', 'note',
    ];

    protected function casts(): array
    {
        return ['type' => TransactionType::class, 'amount' => 'int', 'balance_after' => 'int'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Credit transactions are immutable.'));
        static::deleting(fn () => throw new LogicException('Credit transactions are immutable.'));
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CreditAccount::class, 'credit_account_id');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(CreditLot::class, 'credit_lot_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
