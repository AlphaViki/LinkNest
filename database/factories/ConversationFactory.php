<?php

namespace Database\Factories;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ConversationFactory extends Factory
{
    protected $model = Conversation::class;

    public function definition(): array
    {
        // Ensure user1_id < user2_id to satisfy the schema's expected ordering
        $userA = User::factory()->active()->create();
        $userB = User::factory()->active()->create();
        [$u1, $u2] = $userA->id < $userB->id ? [$userA->id, $userB->id] : [$userB->id, $userA->id];

        return [
            'user1_id'        => $u1,
            'user2_id'        => $u2,
            'origin'          => 'request',
            'disconnected_at' => null,
        ];
    }
}
