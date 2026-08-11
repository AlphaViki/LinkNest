<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SendRejectionEmail extends Mailable implements ShouldQueue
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
            subject: 'Update on your ' . config('app.name') . ' account request',
        );
    }

    public function content(): Content
    {
        $app  = e(config('app.name'));
        $name = e($this->user->name);

        return new Content(
            htmlString: "
                <p>Hi {$name},</p>
                <p>After reviewing your request, we're unable to approve your {$app} account at this time.</p>
                <p>If you believe this is an error, please contact the person who invited you.</p>
            "
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
