<?php

namespace App\Modules\Membership\Models;

use Illuminate\Database\Eloquent\Model;

/** One dated membership period. Periods stack; a member is a member while any is current. */
class Membership extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'source', 'starts_at', 'ends_at', 'source_type', 'source_id', 'note'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            'trial' => 'دوره آزمایشی',
            'package' => 'بسته عضویت',
            'referral_reward' => 'پاداش معرفی دوستان',
            'admin' => 'هدیه پشتیبانی',
            default => $this->source,
        };
    }
}
