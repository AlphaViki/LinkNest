<?php

namespace Database\Factories;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

class MessageFactory extends Factory
{
    protected $model = Message::class;

    public function definition(): array
    {
        $conv = Conversation::factory()->create();

        return [
            'conversation_id' => $conv->id,
            'sender_id'       => $conv->user1_id,
            'type'            => 'text',
            'body'            => fake()->sentence(),
        ];
    }
}
