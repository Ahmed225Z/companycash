<?php

namespace Database\Factories;

use App\Domain\Access\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * The role is the manager's, and that is a decision rather than a
     * convenience: for the first eleven phases of this system there was
     * one account and it could do everything, so a test that says
     * `User::factory()` means "somebody working on this system" and goes
     * on meaning it. A test about what a role may not do names its role
     * (`->officeManager()`, `->sales()`), which is also what makes those
     * tests read as statements about the matrix.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => Role::Manager->value,
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function role(Role $role): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => $role->value,
        ]);
    }

    public function manager(): static
    {
        return $this->role(Role::Manager);
    }

    public function officeManager(): static
    {
        return $this->role(Role::OfficeManager);
    }

    public function sales(): static
    {
        return $this->role(Role::Sales);
    }

    /**
     * An account with no role at all: it can do nothing, which is what
     * the nullable column is supposed to guarantee.
     */
    public function roleless(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
