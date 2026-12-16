<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\Agenda\AgendaService;
use App\Services\Site\SiteCatalog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Richiesta di appuntamento dalla scheda veicolo: stesse difese del modulo richieste
 * (campo trappola, tempo minimo, limite per IP, chiave d'invio). L'orario resta occupato
 * finché il rivenditore non conferma o rifiuta.
 */
class AppointmentController extends Controller
{
    public function store(Request $request, SiteCatalog $catalog, TenantContext $context, AgendaService $agenda): RedirectResponse
    {
        $back = url()->previous().'#appuntamento';

        if (filled($request->input('website')) || $this->tooFast($request->input('started_at'))) {
            return redirect()->to($back)->with('appointment_sent', 'ok');
        }

        $ipHash = hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
        $key = 'appointment:'.$context->idOrFail().':'.$ipHash;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['slot' => 'Hai inviato troppe richieste. Riprova tra qualche minuto o contattaci per telefono.'])
                ->errorBag('appointment')->redirectTo($back);
        }

        $validator = validator($request->all(), [
            'slot' => ['required', 'regex:/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +().\/-]{6,}$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'privacy' => ['accepted'],
            'submission_key' => ['required', 'uuid'],
            'vehicle_id' => ['nullable', 'integer'],
        ], [
            'slot.required' => 'Scegli il giorno e l\'orario.',
            'slot.regex' => 'Scegli il giorno e l\'orario.',
            'name.required' => 'Indica il tuo nome.',
            'email.required' => 'Indica la tua email: ti scriveremo lì la conferma.',
            'email.email' => 'Email non valida.',
            'phone.regex' => 'Numero di telefono non valido.',
            'privacy.accepted' => 'Per inviare la richiesta devi dichiarare di aver letto l\'informativa privacy.',
        ]);
        if ($validator->fails()) {
            throw (new ValidationException($validator))->errorBag('appointment')->redirectTo($back);
        }
        $data = $validator->validated();
        [$data['date'], $data['time']] = explode(' ', $data['slot']);
        RateLimiter::hit($key, 600);

        $entry = isset($data['vehicle_id']) ? $catalog->find((int) $data['vehicle_id']) : null;
        if (isset($data['vehicle_id']) && $entry === null) {
            throw ValidationException::withMessages(['slot' => 'Questo veicolo non è più disponibile. Puoi scriverci dalla pagina Contatti.'])
                ->errorBag('appointment')->redirectTo($back);
        }

        try {
            $appointment = $agenda->request($data, $entry, $ipHash);
        } catch (ValidationException $e) {
            throw $e->errorBag('appointment')->redirectTo($back);
        } catch (UniqueConstraintViolationException) {
            return redirect()->to($back)->with('appointment_sent', 'ok'); // doppio invio concorrente
        }

        return redirect()->to($back)->with('appointment_sent', $appointment->whenLabel());
    }

    private function tooFast(mixed $startedAt): bool
    {
        try {
            $ts = (int) decrypt((string) $startedAt);
        } catch (DecryptException) {
            return true;
        }

        return now()->timestamp - $ts < 3;
    }
}
