<?php

namespace App\Modules\Matching\Models;

use Illuminate\Database\Eloquent\Model;

/** A member's answers compiled for scoring (encrypted). Rebuilt when answers or the ruleset change. */
class MemberCompatibilityVector extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'ruleset_hash', 'source_stamp', 'payload', 'signature', 'compiled_at'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'compiled_at' => 'datetime'];
    }
}
