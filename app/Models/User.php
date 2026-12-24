<?php

namespace App\Models;

use App\Modules\Accounts\Enums\UserStatus;
use App\Modules\Accounts\Models\SocialAccount;
use App\Modules\Accounts\Models\UserConsent;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Models\ProfilePhoto;
use App\Support\Iran\Mobile;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $mobile
 * @property string $first_name
 * @property string $last_name
 * @property UserStatus $status
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'mobile', 'email', 'first_name', 'last_name', 'password',
    ];

    protected $hidden = ['password', 'remember_token', 'username'];

    // The original schema requires a unique, non-null legacy value. Never use it for login.
    protected static function booted(): void
    {
        static::creating(function (self $user) {
            $user->username = bin2hex(random_bytes(16));
        });
    }

    protected $attributes = [
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return [
            'status' => UserStatus::class,
            'mobile_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'questionnaires_seen_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'deletion_due_at' => 'datetime',
            'anonymised_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function consents(): HasMany
    {
        return $this->hasMany(UserConsent::class);
    }

    public function profile(): HasOne
    {
        return $this->hasOne(MemberProfile::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ProfilePhoto::class);
    }

    public function identityVerifications(): HasMany
    {
        return $this->hasMany(IdentityVerification::class);
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function maskedMobile(): string
    {
        return Mobile::mask($this->mobile);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function isStaff(): bool
    {
        return $this->hasAnyRole(config('zaryab-permissions.staff_roles'));
    }

    public function isMember(): bool
    {
        return $this->hasRole('member');
    }

    /** Where the user lands after signing in. */
    public function homeRoute(): string
    {
        return match (true) {
            $this->isMember() => route('dashboard'),
            $this->isStaff() => route('admin.dashboard'),
            $this->hasRole('center_manager') => route('center.dashboard'),
            $this->hasRole('counselor') => route('counselor.index'),
            $this->hasRole('family') => route('family.index'),
            default => route('account.security'),
        };
    }

    /** Laravel's SMS-style notification routing (used by the SMS channel). */
    public function routeNotificationForSms(): string
    {
        return $this->mobile;
    }
}
