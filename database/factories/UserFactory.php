<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Accounts\Enums\UserStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    private const FIRST_NAMES = ['مریم', 'علی', 'زهرا', 'محمد', 'فاطمه', 'حسین', 'سارا', 'رضا', 'نرگس', 'امیر'];

    private const LAST_NAMES = ['احمدی', 'محمدی', 'حسینی', 'رضایی', 'کریمی', 'موسوی', 'جعفری', 'رحیمی', 'صادقی', 'نوری'];

    public function definition(): array
    {
        return [
            'mobile' => '09'.fake()->unique()->numerify('#########'),
            'mobile_verified_at' => now(),
            'first_name' => fake()->randomElement(self::FIRST_NAMES),
            'last_name' => fake()->randomElement(self::LAST_NAMES),
            'password' => static::$password ??= Hash::make('password1'),
            'password_changed_at' => now(),
            'status' => UserStatus::Active,
            'remember_token' => null,
        ];
    }

    public function suspended(string $reason = 'نقض قوانین'): static
    {
        return $this->state(fn () => [
            'status' => UserStatus::Suspended,
            'suspended_at' => now(),
            'suspension_reason' => $reason,
        ]);
    }

    /** Creates the user with a role (member, support_operator, …). */
    public function withRole(string $role): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole($role));
    }

    public function member(): static
    {
        return $this->withRole('member');
    }
}
