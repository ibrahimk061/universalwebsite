<?php

namespace Database\Factories;

use App\Domain\Identity\Enums\StaffRole;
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

    /**
     * A staff member holding the given roles (roles must be seeded first).
     */
    public function staff(StaffRole ...$roles): static
    {
        return $this->state(fn () => ['is_staff' => true, 'is_active' => true])
            ->afterCreating(function (User $user) use ($roles) {
                $user->syncRoles(array_map(fn (StaffRole $r) => $r->value, $roles));
            });
    }

    /**
     * A storefront customer with a unique Bangladeshi mobile number.
     */
    public function customer(): static
    {
        return $this->state(fn () => [
            'phone' => '+8801'.fake()->unique()->numerify('7########'),
            'is_staff' => false,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
