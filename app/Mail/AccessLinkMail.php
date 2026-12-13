<?php

namespace App\Mail;

use App\Models\UserInvitation;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AccessLinkMail extends Mailable
{
    public function __construct(
        public string $tenantName,
        public string $userName,
        public string $url,
        public string $purpose,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->purpose === UserInvitation::PASSWORD_RESET
            ? "Reimposta la password · {$this->tenantName}"
            : "Attiva il tuo accesso al gestionale · {$this->tenantName}");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.access-link');
    }
}
