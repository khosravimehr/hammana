<?php

namespace App\Modules\Membership\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MembershipPurchase extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'membership_package_id', 'price_rial', 'status'];

    protected function casts(): array
    {
        return ['price_rial' => 'int', 'completed_at' => 'datetime', 'refunded_at' => 'datetime'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(MembershipPackage::class, 'membership_package_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'awaiting_payment' => 'در انتظار پرداخت',
            'completed' => 'فعال‌شده',
            'cancelled' => 'لغو شده',
            'refunded' => 'بازپرداخت‌شده',
            default => $this->status,
        };
    }
}
