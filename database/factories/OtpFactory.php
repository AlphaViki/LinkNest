<?php

namespace Database\Factories;

use App\Models\Otp;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class OtpFactory extends Factory
{
    protected $model = Otp::class;

    public function definition(): array
    {
        return [
            'otp_session_id' => (string) Str::uuid(),
            'user_id'        => User::factory()->active(),
            'code_hash'      => Hash::make('123456'),
            'attempt_count'  => 0,
            'expires_at'     => now()->addMinutes(10),
            'used_at'        => null,
        ];
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinutes(5)]);
    }

    public function used(): static
    {
        return $this->state(fn () => ['used_at' => now()->subMinute()]);
    }
}
