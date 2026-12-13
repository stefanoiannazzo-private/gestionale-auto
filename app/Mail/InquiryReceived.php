<?php

namespace App\Mail;

use App\Models\Inquiry;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InquiryReceived extends Mailable
{
    public function __construct(public Inquiry $inquiry, public string $dealerName, public string $manageUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Nuova richiesta dal sito'.($this->inquiry->vehicle_title ? ': '.$this->inquiry->vehicle_title : ''),
            replyTo: $this->inquiry->email ? [$this->inquiry->email] : [],
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.inquiry-received');
    }
}
