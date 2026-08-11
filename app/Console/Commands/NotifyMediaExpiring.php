<?php

namespace App\Console\Commands;

use App\Jobs\SendWebPushNotification;
use App\Mail\MediaExpiringMail;
use App\Models\Message;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class NotifyMediaExpiring extends Command
{
    protected $signature   = 'app:notify-media-expiring';
    protected $description = 'Notify users when their shared media expires in the next 24 hours';

    public function handle(): void
    {
        $messages = Message::whereNotNull('file_path')
            ->whereNotNull('media_expires_at')
            ->whereNull('expiry_notified_at')
            ->whereBetween('media_expires_at', [now(), now()->addHours(24)])
            ->with('conversation.user1', 'conversation.user2', 'sender')
            ->get();

        foreach ($messages as $message) {
            $conv       = $message->conversation;
            $other      = $conv->user1_id === $message->sender_id ? $conv->user2 : $conv->user1;
            $sender     = $message->sender;
            $senderName = $sender?->name ?? 'Someone';
            $url        = '/chat/' . $conv->id;
            $pushBody   = "Media in your chat with {$senderName} expires in 24 hours";
            $app        = config('app.name');

            foreach ([$sender, $other] as $user) {
                if (!$user) { continue; }
                SendWebPushNotification::dispatch($user->id, $app, $pushBody, $url)
                    ->onQueue('notifications');
                Mail::to($user->email)->queue(new MediaExpiringMail($user, $senderName, $url));
            }

            $message->update(['expiry_notified_at' => now()]);
        }

        $this->info("Notified {$messages->count()} expiring media messages.");
    }
}
