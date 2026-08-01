<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PendingUserRegistered implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public User $user) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('admin.notifications')];
    }

    public function broadcastAs(): string
    {
        return 'PendingUserRegistered';
    }

    public function broadcastWith(): array
    {
        return [
            'user' => [
                'id'         => $this->user->id,
                'name'       => $this->user->name,
                'email'      => $this->user->email,
                'avatar_url' => $this->user->avatar_url,
                'created_at' => $this->user->created_at,
            ],
        ];
    }
}
