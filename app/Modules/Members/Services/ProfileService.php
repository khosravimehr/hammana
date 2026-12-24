<?php

namespace App\Modules\Members\Services;

use App\Models\User;
use App\Modules\Identity\Exceptions\IdentityActionRefused;
use App\Modules\Identity\Services\IdentityVerificationService;
use App\Modules\Members\Enums\Gender;
use App\Modules\Members\Enums\PhotoVisibility;
use App\Modules\Members\Events\ProfileCompleted;
use App\Modules\Members\Models\City;
use App\Modules\Members\Models\MemberProfile;
use App\Support\Audit\AuditLogger;
use App\Support\Iran\NationalId;
use App\Support\Iran\PersianText;
use App\Support\KeyedHash;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Member profile rules: identity data locking, national ID duplicate prevention,
 * and profile completion. Input arrives validated from the UI layer.
 */
class ProfileService
{
    /** Core fields required for a complete profile (field => Persian label). */
    public const REQUIRED = [
        'gender' => 'جنسیت',
        'birth_date' => 'تاریخ تولد',
        'marital_status' => 'وضعیت تأهل',
        'height_cm' => 'قد',
        'province_id' => 'استان',
        'city_id' => 'شهر',
        'education' => 'تحصیلات',
        'occupation' => 'شغل',
    ];

    public function __construct(
        private readonly IdentityVerificationService $identity,
        private readonly ProfileAttributeService $attributes,
        private readonly AuditLogger $audit,
    ) {}

    public function profile(User $user): MemberProfile
    {
        return MemberProfile::firstOrCreate(['user_id' => $user->id]);
    }

    /**
     * Names, gender, birth date, marital status, height. Names, gender and birth date
     * are locked once Service A has verified them.
     *
     * @param  array{first_name: string, last_name: string, gender: string, birth_date: CarbonImmutable, marital_status: string, height_cm: int}  $data
     *
     * @throws IdentityActionRefused when a locked value would change
     */
    public function saveBasics(User $user, array $data): MemberProfile
    {
        $profile = $this->profile($user);
        $first = PersianText::normalize($data['first_name']);
        $last = PersianText::normalize($data['last_name']);
        $gender = Gender::from($data['gender']);
        $birth = $data['birth_date']->startOfDay();

        $identityChanged = PersianText::comparisonKey($first) !== PersianText::comparisonKey($user->first_name)
            || PersianText::comparisonKey($last) !== PersianText::comparisonKey($user->last_name)
            || $profile->birth_date?->format('Y-m-d') !== $birth->format('Y-m-d');
        $genderChanged = $profile->gender !== null && $profile->gender !== $gender;
        $hadBirthDate = $profile->birth_date !== null;

        if (($identityChanged || $genderChanged) && $this->identity->identityLocked($user)) {
            throw new IdentityActionRefused('locked');
        }

        DB::transaction(function () use ($user, $profile, $first, $last, $gender, $birth, $data) {
            $user->forceFill(['first_name' => $first, 'last_name' => $last])->save();
            $profile->fill([
                'gender' => $gender,
                'birth_date' => $birth,
                'marital_status' => $data['marital_status'],
                'height_cm' => (int) $data['height_cm'],
            ])->save();
        });

        if ($identityChanged) {
            // Earlier verification results described different data.
            $this->identity->invalidate($user);

            $fields = array_values(array_filter([
                $user->wasChanged('first_name') ? 'first_name' : null,
                $user->wasChanged('last_name') ? 'last_name' : null,
                $hadBirthDate && $profile->wasChanged('birth_date') ? 'birth_date' : null,
            ]));
            if ($fields !== []) {
                $this->audit->log('profile.identity_data_changed', $user, ['fields' => $fields], $user);
            }
        }

        return $this->refreshCompletion($profile);
    }

    /** @param array{province_id: int, city_id: int, education: string, occupation: string} $data */
    public function saveLocation(User $user, array $data): MemberProfile
    {
        $city = City::whereKey($data['city_id'])->where('province_id', $data['province_id'])->first();
        if ($city === null) {
            throw new InvalidArgumentException('City does not belong to the province.');
        }

        $profile = $this->profile($user);
        $profile->fill([
            'province_id' => $city->province_id,
            'city_id' => $city->id,
            'education' => $data['education'],
            'occupation' => PersianText::normalize($data['occupation']),
        ])->save();

        return $this->refreshCompletion($profile);
    }

    /**
     * @param  array{lifestyle: ?string, expectations: ?string, bio: ?string}  $texts
     * @param  array<string, mixed>  $extra  configurable attribute values, key => value
     */
    public function saveAbout(User $user, array $texts, array $extra): MemberProfile
    {
        $profile = $this->profile($user);

        DB::transaction(function () use ($user, $profile, $texts, $extra) {
            $profile->fill(array_map(fn ($v) => filled($v) ? PersianText::normalize($v) : null, [
                'lifestyle' => $texts['lifestyle'] ?? null,
                'expectations' => $texts['expectations'] ?? null,
                'bio' => $texts['bio'] ?? null,
            ]))->save();

            $this->attributes->save($user, $this->attributes->active(), $extra);
        });

        return $this->refreshCompletion($profile);
    }

    public function savePhotoVisibility(User $user, PhotoVisibility $visibility): void
    {
        $profile = $this->profile($user);
        $profile->photo_visibility = $visibility;

        if ($profile->isDirty('photo_visibility')) {
            $profile->save();
            $this->audit->log('profile.photo_visibility_changed', $user, ['visibility' => $visibility->value], $user);
        }
    }

    /**
     * Stores the national ID (encrypted + keyed hash). A national ID can belong to one
     * account only; the member gets a generic message and staff get an audit entry.
     *
     * @throws IdentityActionRefused invalid_national_id | locked | duplicate
     */
    public function setNationalId(User $user, #[\SensitiveParameter] string $input): void
    {
        $nationalId = NationalId::normalize($input);
        if ($nationalId === null) {
            throw new IdentityActionRefused('invalid_national_id');
        }

        if ($this->identity->identityLocked($user)) {
            throw new IdentityActionRefused('locked');
        }

        $profile = $this->profile($user);
        $hash = KeyedHash::make('national_id', $nationalId);

        if ($profile->national_id_hash === $hash) {
            return; // unchanged
        }

        $owner = MemberProfile::where('national_id_hash', $hash)->where('user_id', '!=', $user->id)->value('user_id');
        if ($owner !== null) {
            $this->audit->log('identity.duplicate_national_id', $user, ['existing_user_id' => $owner], $user);

            throw new IdentityActionRefused('duplicate');
        }

        try {
            $profile->forceFill(['national_id' => $nationalId, 'national_id_hash' => $hash])->save();
        } catch (UniqueConstraintViolationException) {
            // Lost a race with another account submitting the same national ID.
            $this->audit->log('identity.duplicate_national_id', $user, ['race' => true], $user);

            throw new IdentityActionRefused('duplicate');
        }

        $this->identity->invalidate($user);
        $this->audit->log('profile.national_id_set', $user, [], $user);
    }

    /** Re-evaluates completion and stamps/clears completed_at. */
    public function refreshCompletion(MemberProfile $profile): MemberProfile
    {
        $complete = $this->missing($profile) === [];

        if ($complete && $profile->completed_at === null) {
            $profile->forceFill(['completed_at' => now()])->save();
            ProfileCompleted::dispatch($profile->user ?? User::find($profile->user_id));
        } elseif (! $complete && $profile->completed_at !== null) {
            $profile->forceFill(['completed_at' => null])->save();
        }

        return $profile;
    }

    /** @return list<string> Persian labels of what is still missing */
    public function missing(MemberProfile $profile): array
    {
        $missing = [];
        foreach (self::REQUIRED as $field => $label) {
            if (blank($profile->getAttribute($field))) {
                $missing[] = $label;
            }
        }

        $user = $profile->relationLoaded('user') ? $profile->user : User::find($profile->user_id);

        return [...$missing, ...$this->attributes->missingRequired($user)];
    }
}
