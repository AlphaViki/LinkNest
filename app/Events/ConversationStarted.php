<?php

namespace App\Events;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ConversationStarted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Conversation $conversation,
        public User $withUser,
        public int $recipientId,
        public string $origin = 'invite'
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('presence.' . $this->recipientId)];
    }

    public function broadcastAs(): string
    {
        return 'ConversationStarted';
    }

    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversation->id,
            'with_user' => [
                'id'         => $this->withUser->id,
                'name'       => $this->withUser->name,
                'avatar_url' => $this->withUser->avatar_url,
            ],
            'origin' => $this->origin,
        ];
    }
}
