<?php

namespace App\Modules\Matching\Models;

use Illuminate\Database\Eloquent\Model;

/** Internal: which member's non-negotiable answer decided a hard incompatibility. Never shown to the other member. */
class DealBreakerResult extends Model
{
    public $timestamps = false;

    protected $fillable = ['compatibility_calculation_id', 'holder_user_id', 'question_id', 'outcome'];
}
