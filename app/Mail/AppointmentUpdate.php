<?php

namespace App\Mail;

use App\Models\Appointment;
use App\Services\Site\SiteCatalog;
use App\Support\Presenters\SiteVehiclePresenter;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Al cliente: esito dell'appuntamento (confirmed, declined, cancelled). La conferma porta in allegato
 * l'evento da aggiungere al calendario (.ics). Le risposte vanno all'email del rivenditore.
 * Email HTML (cornice mail.layout, con foto del veicolo e logo incorporati) più la versione in
 * testo semplice, dove i dati sono stampati senza escape HTML.
 *
 * @property array<string, mixed> $site
 */
class AppointmentUpdate extends Mailable
{
    /**
     * @param  array<string, mixed>  $site
     * @param  array{data: string, mime: string}|null  $logo
     */
    public function __construct(
        public Appointment $appointment,
        public string $kind,
        public array $site,
        public ?string $dealerEmail,
        public ?string $photo = null,
        public ?array $logo = null,
    ) {
        // Calcolato qui, nel contesto del rivenditore (la vista può essere resa anche dopo).
        $this->rebookUrl = $this->rebookUrl();
    }

    public string $rebookUrl;

    public function envelope(): Envelope
    {
        $name = (string) $this->site['name'];
        $subject = match ($this->kind) {
            'confirmed' => "Appuntamento confermato · {$name}",
            'declined' => "Appuntamento non disponibile · {$name}",
            default => "Appuntamento annullato · {$name}",
        };

        return new Envelope(
            from: new Address((string) config('mail.from.address'), $name),
            replyTo: $this->dealerEmail ? [$this->dealerEmail] : [],
            subject: $subject,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.appointment-update-html', text: 'mail.appointment-update', with: [
            'calendarUrl' => $this->googleCalendarUrl(),
            'siteUrl' => route('root'),
            'preheader' => $this->appointment->whenLabel().($this->appointment->vehicle_title ? ' · '.$this->appointment->vehicle_title : ''),
        ]);
    }

    /** Evento precompilato in Google Calendar (l'allegato .ics resta per Apple e Outlook). */
    public function googleCalendarUrl(): string
    {
        $a = $this->appointment;
        $fmt = fn ($d) => $d->utc()->format('Ymd\THis\Z');

        return 'https://calendar.google.com/calendar/render?'.http_build_query(array_filter([
            'action' => 'TEMPLATE',
            'text' => 'Appuntamento '.$this->site['name'].($a->vehicle_title ? ' · '.$a->vehicle_title : ''),
            'dates' => $fmt($a->startsAt()).'/'.$fmt($a->endsAt()),
            'location' => $this->site['address'],
            'details' => $this->site['phone'] ? 'Per spostare o annullare chiama '.$this->site['phone'] : null,
        ]), '', '&', PHP_QUERY_RFC3986);
    }

    /** Scheda del veicolo, se ancora sul sito, altrimenti la home: da lì si sceglie un altro orario. */
    private function rebookUrl(): string
    {
        $entry = $this->appointment->stockEntry;
        if ($entry !== null && app(SiteCatalog::class)->query()->where('stock_entries.id', $entry->id)->exists()) {
            return SiteVehiclePresenter::url($entry).'#appuntamento';
        }

        return route('root');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        if ($this->kind !== 'confirmed') {
            return [];
        }

        return [Attachment::fromData(fn () => $this->ics(), 'appuntamento.ics')->withMime('text/calendar; charset=utf-8; method=PUBLISH')];
    }

    public function ics(): string
    {
        $a = $this->appointment;
        $fmt = fn ($d) => $d->utc()->format('Ymd\THis\Z');
        $esc = fn (?string $s) => str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], (string) $s);
        $summary = 'Appuntamento '.$this->site['name'].($a->vehicle_title ? ' · '.$a->vehicle_title : '');
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'gestionale';

        return implode("\r\n", array_filter([
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Gestionale Auto//Agenda//IT',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:appuntamento-'.$a->tenant_id.'-'.$a->id.'@'.$host,
            'DTSTAMP:'.$fmt(now()),
            'DTSTART:'.$fmt($a->startsAt()),
            'DTEND:'.$fmt($a->endsAt()),
            'SUMMARY:'.$esc($summary),
            $this->site['address'] ? 'LOCATION:'.$esc($this->site['address']) : null,
            $this->site['phone'] ? 'DESCRIPTION:'.$esc('Per spostare o annullare chiama '.$this->site['phone']) : null,
            'END:VEVENT',
            'END:VCALENDAR',
        ]))."\r\n";
    }
}
