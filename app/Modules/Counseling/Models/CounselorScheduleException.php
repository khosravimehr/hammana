<?php

namespace App\Modules\Counseling\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A dated change to the weekly schedule: `closed` (holiday, leave, absence) or `extra`
 * (additional hours). counselor_id null = the whole center (closed only).
 */
class CounselorScheduleException extends Model
{
    protected $fillable = ['counselor_id', 'starts_at', 'ends_at', 'kind', 'methods', 'reason'];

    protected function casts(): array
    {
        return ['counselor_id' => 'int', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'methods' => 'array'];
    }

    public function counselor(): BelongsTo
    {
        return $this->belongsTo(Counselor::class);
    }
}
