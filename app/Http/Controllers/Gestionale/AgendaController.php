<?php

namespace App\Http\Controllers\Gestionale;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AvailabilityClosure;
use App\Models\AvailabilityRule;
use App\Models\StockEntry;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Agenda\AgendaService;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agenda appuntamenti (permesso customers.manage): richieste dal sito da confermare o rifiutare,
 * appuntamenti inseriti a mano. Le disponibilità (fasce e chiusure) si cambiano con settings.manage.
 */
class AgendaController extends Controller
{
    private const MAIL_LABELS = [
        'pending' => 'Email al cliente in invio',
        'sent' => 'Email al cliente inviata',
        'failed' => 'Email al cliente non riuscita',
        'skipped' => 'Nessuna email al cliente (indirizzo mancante)',
    ];

    private const NOTIFY_LABELS = [
        'failed' => 'Avviso via email non riuscito',
        'skipped' => 'Avviso via email non inviato: manca l\'indirizzo nelle impostazioni',
    ];

    public function index(Request $request, AgendaService $agenda): Response
    {
        $view = in_array($request->query('vista'), ['calendario', 'da-confermare', 'in-programma', 'archivio', 'disponibilita'], true)
            ? $request->query('vista') : 'calendario';
        $today = $agenda->now()->toDateString();
        $toConfirm = Appointment::query()->where('status', 'requested')->count();

        /** @var User $user */
        $user = $request->user();
        $settings = TenantSetting::current();

        $appointments = null;
        if (! in_array($view, ['disponibilita', 'calendario'], true)) {
            $query = Appointment::query()->with(['stockEntry.vehicle.make', 'stockEntry.vehicle.model', 'decider']);
            match ($view) {
                'da-confermare' => $query->where('status', 'requested')->orderBy('date')->orderBy('start_time'),
                'in-programma' => $query->whereIn('status', Appointment::ACTIVE)->where('date', '>=', $today)->orderBy('date')->orderBy('start_time'),
                default => $query->where(fn ($q) => $q->where('date', '<', $today)->orWhereIn('status', ['declined', 'cancelled']))
                    ->orderByDesc('date')->orderByDesc('start_time'),
            };
            $appointments = $query->paginate(50)->withQueryString()->through(fn (Appointment $a) => $this->row($a, $today));
        }

        return Inertia::render('Gestionale/Agenda/Index', [
            'view' => $view,
            'appointments' => $appointments,
            'counts' => [
                'toConfirm' => $toConfirm,
                'upcoming' => Appointment::query()->whereIn('status', Appointment::ACTIVE)->where('date', '>=', $today)->count(),
            ],
            'today' => $today,
            'availability' => $view === 'disponibilita' ? $this->availability($settings, $agenda) : null,
            'calendar' => $view === 'calendario' ? $this->calendar($request, $agenda, $today) : null,
            'canEditAvailability' => $user->hasPermission(Permission::SettingsManage),
            'bookingOpen' => $agenda->bookingOpen($settings),
            'vehicles' => StockEntry::query()->with(['vehicle.make', 'vehicle.model'])
                ->where('editorial_status', '<>', 'archived')->where('commercial_status', '<>', 'sold')
                ->latest('id')->limit(500)->get()
                ->map(fn (StockEntry $e) => ['value' => (string) $e->id, 'label' => $e->optionLabel()])->all(),
            'slotMinutes' => (int) $settings->appointment_slot_minutes,
        ]);
    }

    public function store(Request $request, AgendaService $agenda): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'vehicle_id' => ['nullable', 'integer'],
            'send_mail' => ['boolean'],
        ], [
            'end_time.after' => 'L\'ora di fine deve essere dopo l\'inizio.',
            'name.required' => 'Indica il nome del cliente.',
        ]);
        $entry = isset($data['vehicle_id']) ? StockEntry::query()->find($data['vehicle_id']) : null;
        if (isset($data['vehicle_id']) && $entry === null) {
            throw ValidationException::withMessages(['vehicle_id' => 'Veicolo non trovato.']);
        }
        $a = $agenda->createManual($data, $entry, $request->user());

        return back()->with('status', 'Appuntamento inserito per '.$a->whenLabel().'.');
    }

    public function confirm(Request $request, Appointment $appointment, AgendaService $agenda): RedirectResponse
    {
        $agenda->confirm($appointment, $request->user());

        return back()->with('status', $appointment->email
            ? 'Appuntamento confermato: abbiamo scritto a '.$appointment->email.'.'
            : 'Appuntamento confermato.');
    }

    public function decline(Request $request, Appointment $appointment, AgendaService $agenda): RedirectResponse
    {
        $data = $request->validate(['message' => ['nullable', 'string', 'max:1000']]);
        $wasRequest = $appointment->status === 'requested';
        $agenda->decline($appointment, $request->user(), $data['message'] ?? null);

        return back()->with('status', ($wasRequest ? 'Richiesta rifiutata' : 'Appuntamento annullato')
            .($appointment->email ? ': il cliente riceve un\'email.' : '.'));
    }

    public function resend(Appointment $appointment, AgendaService $agenda): RedirectResponse
    {
        $agenda->resendMail($appointment);
        $appointment->refresh();

        return back()->with('status', $appointment->customer_mail_status === 'sent' ? 'Email inviata di nuovo.' : 'Invio non riuscito: riprova più tardi.');
    }

    public function updateAvailability(Request $request, AuditLogger $audit, TenantContext $context): RedirectResponse
    {
        $data = $request->validate([
            'appointments_enabled' => ['required', 'boolean'],
            'appointment_slot_minutes' => ['required', 'integer', Rule::in(config('agenda.slot_minutes'))],
            'appointment_min_notice_hours' => ['required', 'integer', 'min:0', 'max:'.config('agenda.max_notice_hours')],
            'appointment_days_ahead' => ['required', 'integer', 'min:1', 'max:'.config('agenda.max_days_ahead')],
            'rules' => ['array', 'max:50'],
            'rules.*.weekday' => ['required', 'integer', 'between:1,7'],
            'rules.*.start_time' => ['required', 'date_format:H:i'],
            'rules.*.end_time' => ['required', 'date_format:H:i'],
        ], [
            'rules.*.start_time.required' => 'Indica l\'ora di inizio.',
            'rules.*.end_time.required' => 'Indica l\'ora di fine.',
        ]);

        $rules = collect($data['rules'] ?? []);
        $errors = [];
        foreach ($rules as $i => $r) {
            if ($r['end_time'] <= $r['start_time']) {
                $errors["rules.$i.end_time"] = 'La fine deve essere dopo l\'inizio.';
            }
        }
        foreach ($rules->groupBy('weekday') as $list) {
            $sorted = $list->sortBy('start_time')->values();
            for ($k = 1; $k < $sorted->count(); $k++) {
                if ($sorted[$k]['start_time'] < $sorted[$k - 1]['end_time']) {
                    $i = $rules->search($sorted[$k]);
                    $errors["rules.$i.start_time"] = 'Si sovrappone a un\'altra fascia dello stesso giorno.';
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($data, $rules) {
            TenantSetting::current()->forceFill([
                'appointments_enabled' => $data['appointments_enabled'],
                'appointment_slot_minutes' => $data['appointment_slot_minutes'],
                'appointment_min_notice_hours' => $data['appointment_min_notice_hours'],
                'appointment_days_ahead' => $data['appointment_days_ahead'],
            ])->save();
            AvailabilityRule::query()->delete();
            foreach ($rules as $r) {
                AvailabilityRule::query()->create($r);
            }
        });
        $audit->log('agenda.availability_updated', null, ['fasce' => $rules->count(), 'attivo' => (bool) $data['appointments_enabled']], $context->id());

        return back()->with('status', 'Disponibilità salvate.');
    }

    public function storeClosure(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'note' => ['nullable', 'string', 'max:120'],
        ], ['ends_on.after_or_equal' => 'L\'ultimo giorno non può essere prima del primo.']);
        AvailabilityClosure::query()->create(['starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'] ?? $data['starts_on'], 'note' => $data['note'] ?? null]);

        return back()->with('status', 'Chiusura aggiunta: in quei giorni il sito non propone orari.');
    }

    public function destroyClosure(AvailabilityClosure $closure): RedirectResponse
    {
        $closure->delete();

        return back()->with('status', 'Chiusura tolta.');
    }

    /** @return array<string, mixed> */
    private function row(Appointment $a, string $today): array
    {
        return [
            'id' => $a->id,
            'date' => $a->date->toDateString(),
            'day_label' => ucfirst($a->startsAt()->locale('it')->isoFormat('dddd D MMMM YYYY')),
            'start' => $a->startHm(),
            'end' => $a->endHm(),
            'past' => $a->date->toDateString() < $today,
            'name' => $a->name,
            'email' => $a->email,
            'phone' => $a->phone,
            'notes' => $a->notes,
            'vehicle_id' => $a->stock_entry_id,
            'vehicle_title' => $a->stockEntry?->displayTitle() ?? $a->vehicle_title,
            'source' => $a->source,
            'status' => $a->status,
            'status_label' => Appointment::STATUS_LABELS[$a->status] ?? $a->status,
            'notification' => self::NOTIFY_LABELS[$a->notification_status] ?? null,
            'customer_mail' => $a->customer_mail_status ? self::MAIL_LABELS[$a->customer_mail_status] ?? null : null,
            'customer_mail_failed' => $a->customer_mail_status === 'failed',
            'decision_message' => $a->decision_message,
            'decided_by' => $a->decider?->name,
            'decided_at' => $a->decided_at?->toIso8601String(),
            'created_at' => $a->created_at?->toIso8601String(),
        ];
    }

    /**
     * Calendario giorno/settimana/mese: appuntamenti attivi del periodo, fasce orarie e chiusure
     * per colorare gli spazi liberi, limiti della griglia oraria.
     *
     * @return array<string, mixed>
     */
    private function calendar(Request $request, AgendaService $agenda, string $today): array
    {
        $mode = in_array($request->query('modo'), ['giorno', 'settimana', 'mese'], true) ? $request->query('modo') : 'settimana';
        try {
            $anchor = CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->query('data'), config('agenda.timezone')) ?: null;
        } catch (\Throwable) {
            $anchor = null;
        }
        $anchor ??= CarbonImmutable::parse($today, config('agenda.timezone'));

        [$from, $to] = match ($mode) {
            'giorno' => [$anchor, $anchor],
            'settimana' => [$anchor->startOfWeek(CarbonImmutable::MONDAY), $anchor->startOfWeek(CarbonImmutable::MONDAY)->addDays(6)],
            default => [$anchor->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY), $anchor->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)],
        };

        $events = Appointment::query()->with(['stockEntry.vehicle.make', 'stockEntry.vehicle.model', 'decider'])
            ->whereIn('status', Appointment::ACTIVE)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('date')->orderBy('start_time')->get()
            ->map(fn (Appointment $a) => $this->row($a, $today))->all();

        $rules = AvailabilityRule::query()->orderBy('weekday')->orderBy('start_time')->get();
        $hours = collect($rules)->flatMap(fn (AvailabilityRule $r) => [$r->startHm(), $r->endHm()])
            ->merge(collect($events)->flatMap(fn ($e) => [$e['start'], $e['end']]));
        $minHour = min(8, (int) substr((string) ($hours->min() ?? '08:00'), 0, 2));
        $maxHm = (string) ($hours->max() ?? '19:00');
        $maxHour = max(19, (int) substr($maxHm, 0, 2) + (substr($maxHm, 3, 2) !== '00' ? 1 : 0));

        $titles = [
            'giorno' => ucfirst($anchor->locale('it')->isoFormat('dddd D MMMM YYYY')),
            'settimana' => $from->month === $to->month
                ? $from->day.'–'.$to->day.' '.$to->locale('it')->isoFormat('MMMM YYYY')
                : $from->locale('it')->isoFormat('D MMM').' – '.$to->locale('it')->isoFormat('D MMM YYYY'),
            'mese' => ucfirst($anchor->locale('it')->isoFormat('MMMM YYYY')),
        ];
        $step = ['giorno' => 'addDay', 'settimana' => 'addWeek', 'mese' => 'addMonth'][$mode];
        $back = ['giorno' => 'subDay', 'settimana' => 'subWeek', 'mese' => 'subMonth'][$mode];

        return [
            'mode' => $mode,
            'anchor' => $anchor->toDateString(),
            'month' => $anchor->format('Y-m'),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'title' => $titles[$mode],
            'prev' => $anchor->{$back}()->toDateString(),
            'next' => $anchor->{$step}()->toDateString(),
            'events' => $events,
            'rules' => $rules->map(fn (AvailabilityRule $r) => ['weekday' => $r->weekday, 'start_time' => $r->startHm(), 'end_time' => $r->endHm()])->all(),
            'closures' => AvailabilityClosure::query()->where('ends_on', '>=', $from->toDateString())->where('starts_on', '<=', $to->toDateString())->get()
                ->map(fn (AvailabilityClosure $c) => ['starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on->toDateString(), 'note' => $c->note])->all(),
            'min_hour' => $minHour,
            'max_hour' => min(24, $maxHour),
        ];
    }

    /** @return array<string, mixed> */
    private function availability(TenantSetting $settings, AgendaService $agenda): array
    {
        $slots = $agenda->freeSlots($settings);

        return [
            'appointments_enabled' => (bool) $settings->appointments_enabled,
            'appointment_slot_minutes' => (int) $settings->appointment_slot_minutes,
            'appointment_min_notice_hours' => (int) $settings->appointment_min_notice_hours,
            'appointment_days_ahead' => (int) $settings->appointment_days_ahead,
            'slot_options' => config('agenda.slot_minutes'),
            'rules' => AvailabilityRule::query()->orderBy('weekday')->orderBy('start_time')->get()
                ->map(fn (AvailabilityRule $r) => ['weekday' => $r->weekday, 'start_time' => $r->startHm(), 'end_time' => $r->endHm()])->all(),
            'closures' => AvailabilityClosure::query()->where('ends_on', '>=', $agenda->now()->toDateString())->orderBy('starts_on')->get()
                ->map(fn (AvailabilityClosure $c) => ['id' => $c->id, 'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on->toDateString(), 'note' => $c->note])->all(),
            'preview' => array_slice($slots, 0, 7),
            'free_total' => array_sum(array_map(fn ($d) => count($d['times']), $slots)),
        ];
    }
}
