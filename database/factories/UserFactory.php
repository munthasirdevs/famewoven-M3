<?php

namespace Database\Factories;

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
    public function configure(): static
    {
        // Reproduce pre-migration fixtures with the corresponding page grants.
        return $this->afterMaking(function (User $user): void {
            if (in_array($user->role, ['editor', 'viewer'], true)) {
                $pages = ['projects', 'clients', 'applications', 'subscribers', 'traffic', 'activity', 'dashboard'];
                if ($user->role === 'editor') {
                    $pages[] = 'create-work';
                    $pages[] = 'edit-intake';
                }
                $user->staff_pages = $pages;
                $user->role = User::ROLE_STAFF;
            }
        });
    }

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'role' => User::ROLE_STAFF,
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
