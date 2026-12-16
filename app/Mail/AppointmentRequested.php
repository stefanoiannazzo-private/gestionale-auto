<?php

namespace App\Mail;

use App\Models\Appointment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Al rivenditore: nuova richiesta di appuntamento dal sito, da confermare nel gestionale. */
class AppointmentRequested extends Mailable
{
    public function __construct(public Appointment $appointment, public string $dealerName, public string $manageUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Richiesta di appuntamento: '.$this->appointment->startsAt()->locale('it')->isoFormat('ddd D MMM').' ore '.$this->appointment->startHm()
                .($this->appointment->vehicle_title ? ' · '.$this->appointment->vehicle_title : ''),
            replyTo: $this->appointment->email ? [$this->appointment->email] : [],
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.appointment-requested');
    }
}
