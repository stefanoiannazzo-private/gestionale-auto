<?php

namespace App\Services\Agenda;

use App\Jobs\NotifyAppointment;
use App\Jobs\SendAppointmentMail;
use App\Models\Appointment;
use App\Models\AvailabilityClosure;
use App\Models\AvailabilityRule;
use App\Models\StockEntry;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Agenda: calcola gli orari liberi dalle fasce settimanali, dai giorni di chiusura e dagli
 * appuntamenti già presi; registra le richieste dal sito senza doppie prenotazioni dello stesso orario
 * (blocco sulla riga delle impostazioni del tenant) e invia le email di esito al cliente.
 */
class AgendaService
{
    public function __construct(private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('agenda.timezone'));
    }

    /** Il sito propone gli appuntamenti solo se attivi e con almeno una fascia oraria. */
    public function bookingOpen(?TenantSetting $settings = null): bool
    {
        $settings ??= TenantSetting::current();

        return $settings->appointments_enabled && AvailabilityRule::query()->exists();
    }

    /**
     * Orari prenotabili dal sito, raggruppati per giorno.
     *
     * @return list<array{date: string, label: string, short: string, times: list<string>}>
     */
    public function freeSlots(?TenantSetting $settings = null): array
    {
        $settings ??= TenantSetting::current();
        if (! $this->bookingOpen($settings)) {
            return [];
        }
        $minutes = max(5, (int) $settings->appointment_slot_minutes);
        $now = $this->now();
        $earliest = $now->addHours((int) $settings->appointment_min_notice_hours);
        $from = $now->startOfDay();
        $to = $from->addDays(max(1, (int) $settings->appointment_days_ahead));

        $rules = AvailabilityRule::query()->orderBy('start_time')->get()->groupBy('weekday');
        $closures = AvailabilityClosure::query()->where('ends_on', '>=', $from->toDateString())->where('starts_on', '<=', $to->toDateString())->get();
        $busy = $this->busy($from->toDateString(), $to->toDateString());

        $days = [];
        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $date = $day->toDateString();
            if ($closures->contains(fn (AvailabilityClosure $c) => $c->starts_on->toDateString() <= $date && $c->ends_on->toDateString() >= $date)) {
                continue;
            }
            $times = [];
            foreach ($rules->get($day->dayOfWeekIso, collect()) as $rule) {
                /** @var AvailabilityRule $rule */
                $start = CarbonImmutable::parse($date.' '.$rule->startHm(), config('agenda.timezone'));
                $end = CarbonImmutable::parse($date.' '.$rule->endHm(), config('agenda.timezone'));
                for ($t = $start; $t->addMinutes($minutes)->lessThanOrEqualTo($end); $t = $t->addMinutes($minutes)) {
                    $slotEnd = $t->addMinutes($minutes);
                    if ($t->lessThan($earliest) || $this->overlaps($busy[$date] ?? [], $t->format('H:i'), $slotEnd->format('H:i'))) {
                        continue;
                    }
                    $times[$t->format('H:i')] = true;
                }
            }
            if ($times !== []) {
                $keys = array_keys($times);
                sort($keys);
                $days[] = [
                    'date' => $date,
                    'label' => ucfirst($day->locale('it')->isoFormat('dddd D MMMM')),
                    'short' => ucfirst($day->locale('it')->isoFormat('ddd D MMM')),
                    'times' => $keys,
                ];
            }
        }

        return $days;
    }

    /**
     * Richiesta dal sito: l'orario deve essere ancora libero al momento del salvataggio.
     *
     * @param  array{name: string, email: string, phone?: ?string, notes?: ?string, date: string, time: string, submission_key: string}  $data
     */
    public function request(array $data, ?StockEntry $entry, string $ipHash): Appointment
    {
        $appointment = DB::transaction(function () use ($data, $entry, $ipHash) {
            // Serializza le prenotazioni dello stesso rivenditore: due clienti non prendono lo stesso orario.
            $settings = TenantSetting::query()->whereKey(TenantSetting::current()->id)->lockForUpdate()->firstOrFail();

            $existing = Appointment::query()->where('submission_key', $data['submission_key'])->first();
            if ($existing !== null) {
                return $existing;
            }

            $day = collect($this->freeSlots($settings))->firstWhere('date', $data['date']);
            if ($day === null || ! in_array($data['time'], $day['times'], true)) {
                throw ValidationException::withMessages(['slot' => 'Questo orario non è più disponibile: scegline un altro.']);
            }
            $end = CarbonImmutable::parse($data['date'].' '.$data['time'])->addMinutes((int) $settings->appointment_slot_minutes)->format('H:i');

            $a = new Appointment([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            $a->forceFill([
                'stock_entry_id' => $entry?->id,
                'vehicle_title' => $entry?->displayTitle(),
                'date' => $data['date'],
                'start_time' => $data['time'],
                'end_time' => $end,
                'source' => 'site',
                'status' => 'requested',
                'submission_key' => $data['submission_key'],
                'privacy_acknowledged_at' => now(),
                'ip_hash' => $ipHash,
            ])->save();

            return $a;
        });

        if ($appointment->wasRecentlyCreated) {
            try {
                NotifyAppointment::dispatch($appointment->id);
            } catch (Throwable $e) {
                report($e); // l'appuntamento è salvato: l'errore resta registrato su di esso
            }
        }

        return $appointment;
    }

    /**
     * Appuntamento inserito dal gestionale (telefonata, visita): già confermato, anche fuori dalle fasce.
     *
     * @param  array{name: string, email?: ?string, phone?: ?string, notes?: ?string, date: string, start_time: string, end_time: string, send_mail?: bool}  $data
     */
    public function createManual(array $data, ?StockEntry $entry, User $user): Appointment
    {
        if ($this->conflicts($data['date'], $data['start_time'], $data['end_time'])) {
            throw ValidationException::withMessages(['start_time' => 'In questo orario c\'è già un altro appuntamento.']);
        }
        $a = new Appointment(['name' => $data['name'], 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null, 'notes' => $data['notes'] ?? null]);
        $a->forceFill([
            'stock_entry_id' => $entry?->id,
            'vehicle_title' => $entry?->displayTitle(),
            'date' => $data['date'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'source' => 'manual',
            'status' => 'confirmed',
            'notification_status' => 'skipped',
            'created_by' => $user->id,
            'decided_by' => $user->id,
            'decided_at' => now(),
        ])->save();
        $this->audit->log('appointment.created', $a, ['quando' => $a->whenLabel(), 'cliente' => $a->name, 'veicolo' => $a->vehicle_title], $this->context->id());

        if (! empty($data['send_mail']) && $a->email) {
            $this->mailCustomer($a, 'confirmed');
        }

        return $a;
    }

    public function confirm(Appointment $a, User $user): void
    {
        if ($a->status !== 'requested') {
            throw ValidationException::withMessages(['status' => 'Questo appuntamento non è più da confermare.']);
        }
        $a->forceFill(['status' => 'confirmed', 'decided_by' => $user->id, 'decided_at' => now(), 'decision_message' => null])->save();
        $this->audit->log('appointment.confirmed', $a, ['quando' => $a->whenLabel(), 'cliente' => $a->name, 'veicolo' => $a->vehicle_title], $this->context->id());
        $this->mailCustomer($a, 'confirmed');
    }

    /** Rifiuto di una richiesta o annullamento di un appuntamento confermato: l'orario torna libero. */
    public function decline(Appointment $a, User $user, ?string $message): void
    {
        if (! in_array($a->status, Appointment::ACTIVE, true)) {
            throw ValidationException::withMessages(['status' => 'Questo appuntamento è già chiuso.']);
        }
        $kind = $a->status === 'requested' ? 'declined' : 'cancelled';
        $a->forceFill(['status' => $kind, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_message' => $message ?: null])->save();
        $this->audit->log('appointment.'.$kind, $a, ['quando' => $a->whenLabel(), 'cliente' => $a->name, 'veicolo' => $a->vehicle_title], $this->context->id());
        $this->mailCustomer($a, $kind);
    }

    /** Nuovo invio dell'ultima email al cliente (dopo un errore). */
    public function resendMail(Appointment $a): void
    {
        if (in_array($a->status, ['confirmed', 'declined', 'cancelled'], true)) {
            $this->mailCustomer($a, $a->status);
        }
    }

    private function mailCustomer(Appointment $a, string $kind): void
    {
        if (! $a->email) {
            $a->forceFill(['customer_mail_status' => 'skipped', 'customer_mail_error' => 'Il cliente non ha indicato un\'email.'])->save();

            return;
        }
        $a->forceFill(['customer_mail_status' => 'pending', 'customer_mail_error' => null])->save();
        try {
            SendAppointmentMail::dispatch($a->id, $kind);
        } catch (Throwable $e) {
            report($e); // lo stato «failed» è già registrato dal job
        }
    }

    public function conflicts(string $date, string $start, string $end, ?int $ignoreId = null): bool
    {
        $busy = $this->busy($date, $date, $ignoreId);

        return $this->overlaps($busy[$date] ?? [], $start, $end);
    }

    /** @return array<string, list<array{0: string, 1: string}>> orari occupati per giorno */
    private function busy(string $from, string $to, ?int $ignoreId = null): array
    {
        return Appointment::query()
            ->whereIn('status', Appointment::ACTIVE)
            ->whereBetween('date', [$from, $to])
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->get(['id', 'date', 'start_time', 'end_time'])
            ->groupBy(fn (Appointment $a) => $a->date->toDateString())
            ->map(fn (Collection $list) => $list->map(fn (Appointment $a) => [$a->startHm(), $a->endHm()])->values()->all())
            ->all();
    }

    /** @param  list<array{0: string, 1: string}>  $ranges */
    private function overlaps(array $ranges, string $start, string $end): bool
    {
        foreach ($ranges as [$s, $e]) {
            if ($start < $e && $s < $end) {
                return true;
            }
        }

        return false;
    }
}
