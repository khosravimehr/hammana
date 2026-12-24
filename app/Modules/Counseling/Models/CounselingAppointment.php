<?php

namespace App\Modules\Counseling\Models;

use App\Models\User;
use App\Modules\Counseling\Enums\AppointmentStatus;
use App\Modules\Counseling\Enums\CaseTopic;
use App\Modules\Counseling\Enums\ConsultationMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A booked consultation. Created and changed only through AppointmentService. */
class CounselingAppointment extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['meeting_link', 'active_slot'];

    protected function casts(): array
    {
        return [
            'status' => AppointmentStatus::class,
            'method' => ConsultationMethod::class,
            'topic' => CaseTopic::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'decided_at' => 'datetime',
            'contact_shared_at' => 'datetime',
            'meeting_link' => 'encrypted',
        ];
    }

    public function contactWindowOpen(): bool
    {
        return match ($this->status) {
            AppointmentStatus::Pending => $this->starts_at->isFuture(),
            AppointmentStatus::Confirmed => $this->ends_at->isFuture(),
            default => false,
        };
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(CounselingCenter::class, 'counseling_center_id');
    }

    public function counselor(): BelongsTo
    {
        return $this->belongsTo(Counselor::class);
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(CounselingCase::class, 'counseling_case_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(CounselingStatusEvent::class, 'subject_id')->where('subject_type', 'appointment')->latest('id');
    }

    public static function slotKey(int $counselorId, \DateTimeInterface $start): string
    {
        return $counselorId.'@'.$start->format('Y-m-d H:i');
    }

    public function when(): string
    {
        return fa_date($this->starts_at, 'l j F Y').' ساعت '.fa_num($this->starts_at->format('H:i')).' تا '.fa_num($this->ends_at->format('H:i'));
    }
}
