<?php

namespace App\Modules\Membership\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Balance is a cache of the ledger, written only by CreditLedger under a row lock. */
class CreditAccount extends Model
{
    protected $fillable = ['user_id'];

    protected $attributes = ['balance' => 0];

    protected function casts(): array
    {
        return ['balance' => 'int'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lots(): HasMany
    {
        return $this->hasMany(CreditLot::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }
}
