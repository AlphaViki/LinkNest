<?php

namespace App\Mail;

use App\Models\Invite;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SendInviteEmail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [10, 30, 60];
    public int $timeout = 30;

    public function __construct(public Invite $invite)
    {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->invite->inviter->name . ' invited you to LinkNest',
        );
    }

    public function content(): Content
    {
        $inviteUrl = env('APP_FRONTEND_URL', 'http://localhost:5173') . '/register?token=' . $this->invite->token;
        $expiresAt = $this->invite->expires_at->format('D, d M Y H:i') . ' UTC';
        $inviterName = e($this->invite->inviter->name);

        return new Content(
            htmlString: "
                <p>Hi there,</p>
                <p><strong>{$inviterName}</strong> has invited you to join LinkNest — a private chat for friends.</p>
                <p><a href=\"{$inviteUrl}\">Accept Invite &rarr;</a></p>
                <p style=\"color:#6b7280;font-size:0.875em;\">Or copy this link: {$inviteUrl}</p>
                <p style=\"color:#6b7280;font-size:0.875em;\">This invite expires on {$expiresAt}.</p>
            "
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
