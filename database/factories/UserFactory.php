<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name'          => fake()->name(),
            'email'         => fake()->unique()->safeEmail(),
            'password'      => static::$password ??= Hash::make('password'),
            'role'          => 'chat_user',
            'status'        => User::STATUS_ACTIVE,
            'remember_token' => Str::random(10),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => [
            'role'   => 'admin',
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    public function active(): static
    {
        return $this->state(fn () => ['status' => User::STATUS_ACTIVE]);
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => User::STATUS_PENDING]);
    }

    public function deactivated(): static
    {
        return $this->state(fn () => ['status' => User::STATUS_DEACTIVATED]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => ['status' => User::STATUS_REJECTED]);
    }
}
