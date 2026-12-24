<?php

namespace App\Modules\Referrals\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Immutable reward ledger row: N qualified referrals → D membership days. */
class ReferralReward extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'referrals_count', 'days'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Referral rewards are immutable.'));
        static::deleting(fn () => throw new LogicException('Referral rewards are immutable.'));
    }
}
