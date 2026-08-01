<?php

namespace Database\Factories;

use App\Models\ChatRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ChatRequestFactory extends Factory
{
    protected $model = ChatRequest::class;

    public function definition(): array
    {
        return [
            'sender_id'    => User::factory()->active(),
            'receiver_id'  => User::factory()->active(),
            'status'       => 0,
            'expires_at'   => now()->addDays(30),
            'responded_at' => null,
        ];
    }

    public function accepted(): static
    {
        return $this->state(fn () => [
            'status'       => 1,
            'responded_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => [
            'status'       => 2,
            'responded_at' => now(),
        ]);
    }
}
