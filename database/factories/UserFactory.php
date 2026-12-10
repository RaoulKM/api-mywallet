<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'phone' => '2376'.fake()->unique()->numerify('########'),
            'email' => fake()->unique()->safeEmail(),
            'birth_date' => '1995-04-12',
            'pin' => '1234',
            'status' => 'active',
            'phone_verified_at' => now(),
        ];
    }
}
