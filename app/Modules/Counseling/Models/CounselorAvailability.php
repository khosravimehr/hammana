<?php

namespace App\Modules\Counseling\Models;

use App\Modules\Counseling\Enums\ConsultationMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A recurring weekly working interval (weekday 0 = Saturday … 6 = Friday). */
class CounselorAvailability extends Model
{
    public const WEEKDAYS = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];

    protected $fillable = ['weekday', 'starts_at', 'ends_at', 'methods', 'effective_from', 'effective_until'];

    protected function casts(): array
    {
        return ['weekday' => 'int', 'methods' => 'array', 'effective_from' => 'date', 'effective_until' => 'date'];
    }

    public function counselor(): BelongsTo
    {
        return $this->belongsTo(Counselor::class);
    }

    public function allows(ConsultationMethod $method): bool
    {
        return in_array($method->value, $this->methods ?? [], true);
    }

    /** Carbon dayOfWeek (0 = Sunday) → our weekday (0 = Saturday). */
    public static function weekdayOf(\DateTimeInterface $date): int
    {
        return ((int) $date->format('w') + 1) % 7;
    }
}
