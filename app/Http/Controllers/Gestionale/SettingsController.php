<?php

namespace App\Http\Controllers\Gestionale;

use App\Http\Controllers\Controller;
use App\Models\TenantSetting;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Impostazioni essenziali del tenant (permesso settings.manage). */
class SettingsController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('Gestionale/Settings/Edit', [
            'settings' => TenantSetting::current()->only(TenantSetting::EDITABLE),
        ]);
    }

    public function update(Request $request, AuditLogger $audit, TenantContext $context): RedirectResponse
    {
        $data = $request->validate([
            'display_name' => ['nullable', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'vat_number' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9 ]+$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +().\/-]+$/'],
            'whatsapp' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +().\/-]+$/'],
            'address_street' => ['nullable', 'string', 'max:255'],
            'address_city' => ['nullable', 'string', 'max:120'],
            'address_province' => ['nullable', 'string', 'max:4'],
            'address_postal_code' => ['nullable', 'string', 'max:10', 'regex:/^[0-9]{5}$/'],
            'opening_hours' => ['nullable', 'string', 'max:2000'],
            'about' => ['nullable', 'string', 'max:10000'],
            'show_negotiating_on_site' => ['boolean'],
        ], [
            'address_postal_code.regex' => 'Il CAP è composto da 5 cifre.',
            'phone.regex' => 'Numero di telefono non valido.',
            'whatsapp.regex' => 'Numero WhatsApp non valido.',
            'vat_number.regex' => 'Partita IVA non valida.',
        ]);

        // Partita IVA come stringa: nessuna conversione numerica.
        $settings = TenantSetting::current();
        $settings->fill($data);
        $changed = array_keys($settings->getDirty());
        $settings->save();

        if ($changed !== []) {
            $audit->log('tenant.settings_updated', $settings, ['fields' => $changed], $context->id());
        }

        return back()->with('status', 'Impostazioni salvate.');
    }
}
