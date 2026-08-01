<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MediaExpiringMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int   $tries   = 3;
    public array $backoff = [10, 30, 60];

    public function __construct(
        public User   $recipient,
        public string $senderName,
        public string $chatUrl
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Media in your LinkNest chat expires soon');
    }

    public function content(): Content
    {
        $name      = e($this->recipient->name);
        $sender    = e($this->senderName);
        $url       = e(config('app.frontend_url', env('APP_FRONTEND_URL', 'http://localhost:5173')) . $this->chatUrl);

        return new Content(
            htmlString: "
                <p>Hi {$name},</p>
                <p>Media shared in your chat with <strong>{$sender}</strong> will expire in approximately 24 hours. Download any files you'd like to keep before they disappear.</p>
                <p><a href=\"{$url}\">Open chat &rarr;</a></p>
                <p style=\"color:#9ca3af;font-size:0.875em;\">Files are automatically deleted 7 days after being first viewed.</p>
            "
        );
    }
}
