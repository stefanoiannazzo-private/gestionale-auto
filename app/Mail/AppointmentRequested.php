<?php

namespace App\Mail;

use App\Models\Appointment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Al rivenditore: nuova richiesta di appuntamento dal sito, da confermare nel gestionale (HTML con foto, più testo semplice). */
class AppointmentRequested extends Mailable
{
    /**
     * @param  array<string, mixed>  $site
     * @param  array{data: string, mime: string}|null  $logo
     */
    public function __construct(
        public Appointment $appointment,
        public string $dealerName,
        public string $manageUrl,
        public array $site = [],
        public ?string $photo = null,
        public ?array $logo = null,
    ) {}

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
        return new Content(view: 'mail.appointment-requested-html', text: 'mail.appointment-requested', with: [
            'site' => $this->site + ['name' => $this->dealerName, 'address' => null, 'phone' => null],
            'preheader' => $this->appointment->name.' · '.$this->appointment->whenLabel(),
        ]);
    }
}
