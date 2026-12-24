<?php

namespace App\Modules\Members\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileAttributeValue extends Model
{
    protected $fillable = ['user_id', 'profile_attribute_id', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(ProfileAttribute::class, 'profile_attribute_id');
    }
}
