<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SendApprovalEmail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [10, 30, 60];
    public int $timeout = 30;

    public function __construct(public User $user)
    {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your ' . config('app.name') . ' account has been approved',
        );
    }

    public function content(): Content
    {
        $app       = e(config('app.name'));
        $loginUrl  = config('app.frontend_url') . '/login';
        $name      = e($this->user->name);

        return new Content(
            htmlString: "
                <p>Hi {$name},</p>
                <p>Great news — your {$app} account has been approved. You can now log in and start chatting with your friends.</p>
                <p><a href=\"{$loginUrl}\">Log in to {$app} &rarr;</a></p>
            "
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
