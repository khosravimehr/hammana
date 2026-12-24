<?php

namespace App\Modules\Wallet\Models;

use App\Models\User;
use App\Modules\Wallet\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A gateway payment. Changed only by PaymentService. @property PaymentStatus $status */
class PaymentTransaction extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'purpose', 'purchase_id', 'amount_rial', 'gateway'];

    protected $attributes = ['status' => 'created'];

    protected function casts(): array
    {
        return ['status' => PaymentStatus::class, 'amount_rial' => 'int', 'verified_at' => 'datetime'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
