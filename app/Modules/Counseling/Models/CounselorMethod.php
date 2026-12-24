<?php

namespace App\Modules\Counseling\Models;

use App\Modules\Counseling\Enums\ConsultationMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One consultation method (in person / online) of a counselor, with its own session length. */
class CounselorMethod extends Model
{
    protected $fillable = ['method', 'is_enabled', 'session_minutes', 'buffer_minutes', 'location_mode', 'location_address', 'online_provider', 'meeting_link', 'fee_rial'];

    protected $hidden = ['meeting_link'];

    protected function casts(): array
    {
        return ['method' => ConsultationMethod::class, 'is_enabled' => 'bool', 'meeting_link' => 'encrypted'];
    }

    public function counselor(): BelongsTo
    {
        return $this->belongsTo(Counselor::class);
    }

    /** Where an in-person session takes place, as shown to members before booking. */
    public function locationText(): ?string
    {
        if ($this->method !== ConsultationMethod::InPerson) {
            return null;
        }
        if ($this->location_mode === 'custom' && filled($this->location_address)) {
            return $this->location_address;
        }
        $center = $this->counselor->center;

        return trim(($center->city?->name ? $center->city->name.'، ' : '').(string) $center->address) ?: null;
    }
}
