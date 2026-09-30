<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * Staff users. The default is an active receptionist (least privilege); use the role states
 * for anything else and ->for($hotel) to share a hotel between users.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'roles' => [Role::Receptionist],
            'is_active' => true,
            'password_changed_at' => now(),
            'remember_token' => null,
        ];
    }

    public function withRoles(Role ...$roles): static
    {
        return $this->state(fn (): array => ['roles' => Role::normalize($roles)]);
    }

    public function admin(): static
    {
        return $this->withRoles(Role::Admin);
    }

    public function manager(): static
    {
        return $this->withRoles(Role::Manager);
    }

    public function receptionist(): static
    {
        return $this->withRoles(Role::Receptionist);
    }

    public function housekeeping(): static
    {
        return $this->withRoles(Role::Housekeeping);
    }

    public function accountant(): static
    {
        return $this->withRoles(Role::Accountant);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    /**
     * Invited but has not chosen a password yet (cannot log in).
     */
    public function invited(): static
    {
        return $this->state(fn (): array => ['password_changed_at' => null]);
    }

    /**
     * Has an admin-set temporary password ("password") and must change it at first login.
     */
    public function temporaryPassword(): static
    {
        return $this->state(fn (): array => ['password_changed_at' => null]);
    }
}
