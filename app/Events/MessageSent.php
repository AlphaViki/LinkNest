<?php

namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class MessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Message $message) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('conversation.' . $this->message->conversation_id)];
    }

    public function broadcastAs(): string
    {
        return 'MessageSent';
    }

    public function broadcastWith(): array
    {
        $m = $this->message;

        // Sign a URL so the recipient can render media directly from the
        // broadcast without an extra refetch.
        $fileUrl = null;
        if ($m->file_path) {
            try {
                $fileUrl = Storage::disk(config('filesystems.default'))
                    ->temporaryUrl($m->file_path, now()->addHours(24));
            } catch (\Throwable) {
                $fileUrl = null;
            }
        }

        return [
            'id'              => $m->id,
            'conversation_id' => $m->conversation_id,
            'sender_id'       => $m->sender_id,
            'type'            => $m->type,
            'body'            => $m->body,
            'reply_to_id'     => $m->reply_to_id,
            'file_url'        => $fileUrl,
            'file_name'       => $m->file_name,
            'file_size'       => $m->file_size,
            'file_mime'       => $m->file_mime,
            'media_expires_at' => $m->media_expires_at,
            'delivered_at'    => $m->delivered_at,
            'read_at'         => $m->read_at,
            'reactions'       => [],
            'sender'          => $m->sender ? [
                'id'         => $m->sender->id,
                'name'       => $m->sender->name,
                'avatar_url' => $m->sender->avatar_url,
            ] : null,
            'created_at'      => $m->created_at,
        ];
    }
}
