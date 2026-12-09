<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterMaking(function (User $user) {
            if (! Schema::hasColumn('users', 'is_active')) {
                unset($user['is_active'],$user['access_version']);
            }
        })->afterCreating(function (User $user) {
            // Complete internal test fixtures; legacy integration schema precedes these tables.
            if ($user->role !== UserRole::Customer && Schema::hasTable('employees')) {
                $employee = $user->employee()->create(['employee_code' => 'TEST-'.$user->id, 'status' => 'active']);
                if ($user->role === UserRole::Technician) {
                    $employee->technicianProfile()->create(['is_available' => true]);
                }
            }
        });
    }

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
}
