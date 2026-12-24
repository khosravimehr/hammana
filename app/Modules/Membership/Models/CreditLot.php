<?php

namespace App\Modules\Membership\Models;

use App\Modules\Membership\Enums\LotKind;
use Illuminate\Database\Eloquent\Model;

/** @property LotKind $kind */
class CreditLot extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['credit_account_id', 'kind', 'amount', 'remaining', 'expires_at', 'source_type', 'source_id'];

    protected function casts(): array
    {
        return ['kind' => LotKind::class, 'amount' => 'int', 'remaining' => 'int', 'expires_at' => 'datetime'];
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lte(now());
    }
}
