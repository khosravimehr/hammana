<?php

namespace App\Modules\Members\Models;

use App\Models\User;
use App\Modules\Members\Enums\Education;
use App\Modules\Members\Enums\Gender;
use App\Modules\Members\Enums\MaritalStatus;
use App\Modules\Members\Enums\PhotoVisibility;
use App\Support\Iran\NationalId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Private member profile. The national ID is encrypted at rest and hidden from
 * serialization; only ProfileService / IdentityVerificationService write it.
 *
 * @property ?Gender $gender
 * @property ?CarbonImmutable $birth_date
 * @property ?string $national_id
 * @property ?MaritalStatus $marital_status
 * @property ?Education $education
 * @property PhotoVisibility $photo_visibility
 */
class MemberProfile extends Model
{
    protected $fillable = [
        'user_id', 'gender', 'birth_date', 'marital_status', 'height_cm', 'province_id', 'city_id',
        'education', 'occupation', 'lifestyle', 'expectations', 'bio', 'photo_visibility',
    ];

    protected $hidden = ['national_id', 'national_id_hash'];

    protected $attributes = [
        'photo_visibility' => 'verified_members',
    ];

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'birth_date' => 'immutable_date',
            'national_id' => 'encrypted',
            'marital_status' => MaritalStatus::class,
            'education' => Education::class,
            'photo_visibility' => PhotoVisibility::class,
            'height_cm' => 'int',
            'completed_at' => 'datetime',
            'matching_updated_at' => 'datetime',
        ];
    }

    /** Profile fields the compatibility engine reads. */
    public const MATCHING_FIELDS = ['gender', 'birth_date', 'marital_status', 'height_cm', 'province_id', 'city_id', 'education'];

    protected static function booted(): void
    {
        static::creating(function (self $profile) {
            $profile->public_id ??= self::newPublicId();
            $profile->matching_updated_at ??= now();
        });

        static::saving(function (self $profile) {
            if ($profile->exists && $profile->isDirty(self::MATCHING_FIELDS)) {
                $profile->matching_updated_at = now();
            }
        });
    }

    public static function newPublicId(): string
    {
        do {
            $id = Str::lower(Str::random(12));
        } while (self::where('public_id', $id)->exists());

        return $id;
    }

    /** Marks matching data as changed (answers or profile attributes). */
    public static function touchMatching(int $userId): void
    {
        self::where('user_id', $userId)->update(['matching_updated_at' => now()]);
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function age(): ?int
    {
        return $this->birth_date === null
            ? null
            : (int) floor($this->birth_date->diffInYears(CarbonImmutable::now(), absolute: true));
    }

    public function maskedNationalId(): ?string
    {
        return $this->national_id === null ? null : NationalId::mask($this->national_id);
    }

    public function isComplete(): bool
    {
        return $this->completed_at !== null;
    }
}
