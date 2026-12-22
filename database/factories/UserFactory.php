<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    public const PIN = '1234';

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->firstName(),
            'role' => Role::Member,
            'instrument' => fake()->randomElement(['Vocals', 'Guitar', 'Keys', 'Drums', 'Bass']),
            'avatar_from' => '#7CC4FF',
            'avatar_to' => '#1D4ED8',
            'pin_hash' => Hash::make(self::PIN),
            'active' => true,
        ];
    }

    public function role(Role $role): static
    {
        return $this->state(['role' => $role]);
    }

    public function withoutPin(): static
    {
        return $this->state(['pin_hash' => null]);
    }
}
