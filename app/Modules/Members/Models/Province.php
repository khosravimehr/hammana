<?php

namespace App\Modules\Members\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Province extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'sort_order'];

    public function cities(): HasMany
    {
        return $this->hasMany(City::class);
    }
}
