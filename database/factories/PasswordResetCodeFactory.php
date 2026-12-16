<?php

namespace Database\Factories;

use App\Models\PasswordResetCode;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<PasswordResetCode>
 */
class PasswordResetCodeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'email' => fake()->unique()->safeEmail(),
            'reset_code' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(30),
            'used' => false,
            'failed_attempts' => 0,
            'requested_ip' => fake()->ipv4(),
            'created_at' => now(),
        ];
    }
}
