<?php

namespace App\Http\Controllers\Gestionale;

use App\Http\Controllers\Controller;
use App\Services\Platform\SupportAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Ingresso e uscita della modalità assistente sul dominio del rivenditore. */
class SupportController extends Controller
{
    public function start(string $token, Request $request, SupportAccess $support): RedirectResponse
    {
        try {
            $path = $support->redeem($token, $request);
        } catch (\DomainException $e) {
            return redirect()->route('gestionale.login')->with('error', $e->getMessage());
        }

        return redirect()->to($path)->with('status', 'Modalità assistente attiva: ogni azione viene registrata a tuo nome.');
    }

    public function end(Request $request, SupportAccess $support): Response
    {
        return Inertia::location($support->end($request));
    }
}
