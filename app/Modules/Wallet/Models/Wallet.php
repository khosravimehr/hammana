<?php

namespace App\Modules\Wallet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Rial wallet. Balance is a cache, written only by WalletLedger under a row lock. */
class Wallet extends Model
{
    protected $fillable = ['user_id'];

    protected $attributes = ['balance' => 0];

    protected function casts(): array
    {
        return ['balance' => 'int'];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }
}
