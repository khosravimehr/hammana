<?php

namespace App\Modules\Counseling\Models;

use Illuminate\Database\Eloquent\Model;

/** The member's consent for one case: which sections the center may see. Revocable. */
class CounselingConsent extends Model
{
    public $timestamps = false;

    protected $fillable = ['counseling_case_id', 'member_id', 'scope', 'granted_at'];

    protected function casts(): array
    {
        return ['scope' => 'array', 'granted_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function covers(string $section): bool
    {
        return $this->revoked_at === null && in_array($section, $this->scope ?? [], true);
    }
}
