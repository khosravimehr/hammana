<?php

namespace App\Modules\Counseling\Models;

use App\Models\User;
use App\Modules\Counseling\Enums\ApprovalStatus;
use App\Modules\Members\Models\City;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A counseling center. Self-registered (source=self) or created by an admin (source=admin);
 * both follow the same application lifecycle (ApprovalStatus).
 */
class CounselingCenter extends Model
{
    /** Fields frozen once the center is approved (only admins may change them then). */
    public const OFFICIAL_FIELDS = ['name', 'license_no', 'license_issuer', 'license_expires_on', 'center_type'];

    protected $fillable = [
        'name', 'center_type', 'specialties', 'license_no', 'license_issuer', 'license_expires_on',
        'phone', 'email', 'website', 'city_id', 'address', 'postal_code', 'description',
        'representative_name', 'representative_position', 'representative_mobile',
    ];

    protected function casts(): array
    {
        return [
            'status' => ApprovalStatus::class,
            'specialties' => 'array',
            'license_expires_on' => 'date',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function counselors(): HasMany
    {
        return $this->hasMany(Counselor::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(CenterUser::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CounselingDocument::class)->whereNull('counselor_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(CounselingStatusEvent::class, 'subject_id')->where('subject_type', 'center')->latest('id');
    }

    public function licenseExpired(): bool
    {
        return $this->license_expires_on !== null && $this->license_expires_on->lt(today())
            && (bool) setting('counseling.block_expired_license');
    }

    /** Approved, not suspended, license valid: may receive new bookings. */
    public function isOperational(): bool
    {
        return $this->status === ApprovalStatus::Approved && ! $this->licenseExpired();
    }

    public function scopeOperational(Builder $query): Builder
    {
        return $query->where('status', ApprovalStatus::Approved->value)
            ->when((bool) setting('counseling.block_expired_license'), fn ($q) => $q->where(fn ($q) => $q->whereNull('license_expires_on')->orWhere('license_expires_on', '>=', today()->toDateString())));
    }
}
