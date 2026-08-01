<?php

namespace App\Events;

use App\Models\ChatRequest;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ChatRequestReceived implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public ChatRequest $request) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('presence.' . $this->request->receiver_id)];
    }

    public function broadcastAs(): string
    {
        return 'ChatRequestReceived';
    }

    public function broadcastWith(): array
    {
        $sender = $this->request->sender;
        return [
            'request_id' => $this->request->id,
            'sender'     => [
                'id'         => $sender->id,
                'name'       => $sender->name,
                'avatar_url' => $sender->avatar_url,
            ],
            'created_at' => $this->request->created_at,
        ];
    }
}
