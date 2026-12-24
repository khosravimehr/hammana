<?php

namespace App\Modules\Referrals\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One invitation by mobile. Only the keyed hash and a masked form of the number are stored. */
class Referral extends Model
{
    protected $fillable = ['referrer_id', 'invitee_mobile_hash', 'invitee_mobile_masked'];

    protected $hidden = ['invitee_mobile_hash', 'active_key'];

    protected $attributes = ['status' => 'invited'];

    protected function casts(): array
    {
        return ['registered_at' => 'datetime', 'qualified_at' => 'datetime'];
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    public function invitee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invitee_user_id');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'invited' => 'دعوت ارسال شد',
            'registered' => 'ثبت‌نام کرد؛ در انتظار تکمیل',
            'qualified' => 'معرفی موفق',
            'rejected' => 'نامعتبر',
            default => $this->status,
        };
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            'qualified' => 'success',
            'registered' => 'brand',
            'rejected' => 'danger',
            default => 'neutral',
        };
    }
}
