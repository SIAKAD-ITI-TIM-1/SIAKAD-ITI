<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The plain password every factory user is created with.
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
            'user_id' => 'usr_'.Str::uuid(),
            'user_identifier' => fake()->unique()->numerify('115300####'),
            'user_password_hash' => static::$password ??= 'password',
            'user_full_name' => fake()->name(),
            'user_email' => fake()->unique()->safeEmail(),
            'user_email_verified_at' => now(),
            'user_language' => 'ID',
            'user_status' => 'ACTIVE',
        ];
    }

    /**
     * Indicate that the user's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the account is deactivated.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_status' => 'INACTIVE',
        ]);
    }
}
