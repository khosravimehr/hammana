<?php

namespace App\Modules\Members\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class City extends Model
{
    public $timestamps = false;

    protected $fillable = ['province_id', 'name', 'is_capital'];

    protected function casts(): array
    {
        return ['is_capital' => 'bool'];
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }
}
