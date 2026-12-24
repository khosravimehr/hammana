<?php

namespace App\Modules\Counseling\Models;

use App\Models\User;
use App\Modules\Counseling\Enums\CaseStatus;
use App\Modules\Counseling\Enums\CaseTopic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property CaseStatus $status
 * @property CaseTopic $topic
 */
class CounselingCase extends Model
{
    protected $fillable = ['member_id', 'counseling_center_id', 'counselor_id', 'status', 'topic', 'member_note', 'created_by'];

    protected function casts(): array
    {
        return ['status' => CaseStatus::class, 'topic' => CaseTopic::class];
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

    public function consents(): HasMany
    {
        return $this->hasMany(CounselingConsent::class)->orderBy('id');
    }

    public function activeConsent(): HasOne
    {
        return $this->hasOne(CounselingConsent::class)->whereNull('revoked_at')->latestOfMany();
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CounselingNote::class)->orderBy('id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(CounselingAppointment::class)->latest('starts_at');
    }
}
