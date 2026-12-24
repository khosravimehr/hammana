<?php

namespace App\Modules\Membership\Models;

use Illuminate\Database\Eloquent\Model;

/** The single package (spec §11). Edits create a new version; purchases keep theirs. */
class MembershipPackage extends Model
{
    protected $fillable = ['title', 'price_rial', 'credits', 'validity_days', 'credits_expire', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['price_rial' => 'int', 'credits' => 'int', 'validity_days' => 'int', 'credits_expire' => 'bool', 'is_active' => 'bool'];
    }

    public static function current(): ?self
    {
        return self::where('is_active', true)->latest('id')->first();
    }
}
