<?php

namespace App\Events;

use App\Models\ChatRequest;
use App\Models\Conversation;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ChatRequestAccepted implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public ChatRequest $request,
        public Conversation $conversation
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('presence.' . $this->request->sender_id)];
    }

    public function broadcastAs(): string
    {
        return 'ChatRequestAccepted';
    }

    public function broadcastWith(): array
    {
        $receiver = $this->request->receiver;
        return [
            'request_id'      => $this->request->id,
            'conversation_id' => $this->conversation->id,
            'receiver'        => [
                'id'         => $receiver->id,
                'name'       => $receiver->name,
                'avatar_url' => $receiver->avatar_url,
            ],
        ];
    }
}
