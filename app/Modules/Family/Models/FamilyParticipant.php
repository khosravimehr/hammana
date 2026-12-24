<?php

namespace App\Modules\Family\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A relative invited by a member, with the sections the member chose to share. */
class FamilyParticipant extends Model
{
    protected $fillable = ['member_id', 'name', 'relation', 'mobile_hash', 'mobile_masked', 'token_hash', 'permissions'];

    protected $hidden = ['mobile_hash', 'token_hash'];

    protected $attributes = ['status' => 'invited'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'accepted_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(FamilyPermissionEvent::class)->orderBy('id');
    }

    public function can(string $section): bool
    {
        return $this->status === 'active' && in_array($section, $this->permissions ?? [], true);
    }

    public function relationLabel(): string
    {
        return ['mother' => 'مادر', 'father' => 'پدر', 'sibling' => 'خواهر یا برادر', 'other' => 'سایر بستگان'][$this->relation] ?? $this->relation;
    }

    public function statusLabel(): string
    {
        return ['invited' => 'دعوت ارسال شد', 'active' => 'فعال', 'revoked' => 'لغو شده'][$this->status] ?? $this->status;
    }
}
