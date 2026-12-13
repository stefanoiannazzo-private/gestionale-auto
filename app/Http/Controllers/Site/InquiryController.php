<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Jobs\NotifyInquiry;
use App\Models\Inquiry;
use App\Services\Site\SiteCatalog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Richieste dal sito: antispam (campo trappola, tempo minimo di compilazione, limite per IP),
 * chiave d'invio per non duplicare in caso di doppio clic o nuovo invio, salvataggio prima della notifica.
 */
class InquiryController extends Controller
{
    public function store(Request $request, SiteCatalog $catalog, TenantContext $context): RedirectResponse
    {
        $back = $request->input('vehicle_id') ? url()->previous().'#richiesta' : route('site.page.contatti').'#richiesta';

        // Trappola per bot: un campo nascosto compilato o un invio troppo rapido vengono ignorati senza dirlo.
        if (filled($request->input('website')) || $this->tooFast($request->input('started_at'))) {
            return redirect()->to($back)->with('inquiry_sent', true);
        }

        $key = 'inquiry:'.$context->idOrFail().':'.hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['message' => 'Hai inviato troppe richieste. Riprova tra qualche minuto o contattaci per telefono.'])->redirectTo($back);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:255'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:40', 'regex:/^[0-9 +().\/-]{6,}$/'],
            'message' => ['required', 'string', 'min:5', 'max:3000'],
            'privacy' => ['accepted'],
            'submission_key' => ['required', 'uuid'],
            'vehicle_id' => ['nullable', 'integer'],
        ], [
            'name.required' => 'Indica il tuo nome.',
            'email.required_without' => 'Indica un\'email o un numero di telefono per essere ricontattato.',
            'phone.required_without' => 'Indica un numero di telefono o un\'email per essere ricontattato.',
            'phone.regex' => 'Numero di telefono non valido.',
            'message.required' => 'Scrivi il tuo messaggio.',
            'privacy.accepted' => 'Per inviare la richiesta devi dichiarare di aver letto l\'informativa privacy.',
        ]);
        RateLimiter::hit($key, 600);

        $entry = isset($data['vehicle_id']) ? $catalog->find((int) $data['vehicle_id']) : null;
        if (isset($data['vehicle_id']) && $entry === null) {
            throw ValidationException::withMessages(['message' => 'Questo veicolo non è più disponibile. Puoi scriverci dalla pagina Contatti.'])->redirectTo($back);
        }

        $existing = Inquiry::query()->where('submission_key', $data['submission_key'])->first();
        if ($existing === null) {
            try {
                $inquiry = DB::transaction(function () use ($data, $entry, $request) {
                    $i = new Inquiry(['name' => $data['name'], 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null, 'message' => $data['message']]);
                    $i->forceFill([
                        'stock_entry_id' => $entry?->id,
                        'vehicle_title' => $entry?->displayTitle(),
                        'submission_key' => $data['submission_key'],
                        'privacy_acknowledged_at' => now(),
                        'ip_hash' => hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')),
                    ])->save();

                    return $i;
                });
                try {
                    NotifyInquiry::dispatch($inquiry->id);
                } catch (\Throwable $e) {
                    report($e); // la richiesta è salvata: l'errore di notifica resta registrato su di essa
                }
            } catch (UniqueConstraintViolationException) {
                // Invio concorrente con la stessa chiave: la richiesta esiste già.
            }
        }

        return redirect()->to($back)->with('inquiry_sent', true);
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
