<?php

namespace App\Modules\Counseling\Models;

use App\Models\User;
use App\Modules\Counseling\Enums\ApprovalStatus;
use App\Modules\Counseling\Enums\ConsultationMethod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A counselor of one center. Has its own approval lifecycle; a login account (user_id) is
 * optional and only needed for the counselor's own workspace.
 */
class Counselor extends Model
{
    /** Fields frozen once the counselor is approved (only admins may change them then). */
    public const OFFICIAL_FIELDS = ['first_name', 'last_name', 'degree', 'field_of_study', 'license_no', 'license_issuer', 'license_expires_on'];

    protected $fillable = [
        'first_name', 'last_name', 'mobile', 'title', 'degree', 'field_of_study', 'specialty', 'expertise',
        'qualifications', 'license_no', 'license_issuer', 'license_expires_on', 'experience_years', 'languages', 'bio',
    ];

    protected function casts(): array
    {
        return [
            'status' => ApprovalStatus::class,
            'is_active' => 'bool',
            'expertise' => 'array',
            'languages' => 'array',
            'license_expires_on' => 'date',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(CounselingCenter::class, 'counseling_center_id');
    }

    public function methods(): HasMany
    {
        return $this->hasMany(CounselorMethod::class)->chaperone('counselor');
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(CounselorAvailability::class)->orderBy('weekday')->orderBy('starts_at');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CounselingDocument::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(CounselingStatusEvent::class, 'subject_id')->where('subject_type', 'counselor')->latest('id');
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function displayName(): string
    {
        return trim(($this->title ? $this->title.' ' : '').$this->fullName());
    }

    public function licenseExpired(): bool
    {
        return $this->license_expires_on !== null && $this->license_expires_on->lt(today())
            && (bool) setting('counseling.block_expired_license');
    }

    /** Approved, switched on by the center, license valid, and the center can take bookings. */
    public function isBookable(): bool
    {
        return $this->status === ApprovalStatus::Approved && $this->is_active && ! $this->licenseExpired()
            && $this->center->isOperational();
    }

    public function scopeBookable(Builder $query): Builder
    {
        return $query->where('status', ApprovalStatus::Approved->value)->where('is_active', true)
            ->when((bool) setting('counseling.block_expired_license'), fn ($q) => $q->where(fn ($q) => $q->whereNull('license_expires_on')->orWhere('license_expires_on', '>=', today()->toDateString())))
            ->whereHas('center', fn ($q) => $q->operational());
    }

    public function scheduleExceptions(): HasMany
    {
        return $this->hasMany(CounselorScheduleException::class);
    }

    /** Match a single enabled method to its own weekly or temporary hours. */
    public function scopeScheduledFor(Builder $query, ?ConsultationMethod $selected = null): Builder
    {
        $until = today()->addDays((int) setting('counseling.max_advance_days') + 1);

        return $query->where(function ($options) use ($selected, $until) {
            $options->whereRaw('1 = 0');
            foreach (ConsultationMethod::offered() as $method) {
                if ($selected && $selected !== $method) {
                    continue;
                }
                $options->orWhere(fn ($option) => $option
                    ->whereHas('methods', fn ($m) => $m->where('is_enabled', true)->where('method', $method->value))
                    ->where(fn ($hours) => $hours
                        ->whereHas('availabilities', fn ($weekly) => $weekly
                            ->whereJsonContains('methods', $method->value)
                            ->where(fn ($q) => $q->whereNull('effective_from')->orWhere('effective_from', '<', $until->toDateString()))
                            ->where(fn ($q) => $q->whereNull('effective_until')->orWhere('effective_until', '>=', today()->toDateString())))
                        ->orWhereHas('scheduleExceptions', fn ($extra) => $extra
                            ->where('kind', 'extra')->whereJsonContains('methods', $method->value)
                            ->where('starts_at', '<', $until)->where('ends_at', '>', now()))));
            }
        });
    }

    public function method(ConsultationMethod $method): ?CounselorMethod
    {
        return $this->methods->first(fn (CounselorMethod $m) => $m->method === $method);
    }

    /** @return list<ConsultationMethod> enabled here and offered by the platform */
    public function enabledMethods(): array
    {
        $offered = ConsultationMethod::offered();

        return array_values(array_filter($offered, fn ($m) => $this->method($m)?->is_enabled));
    }
}
