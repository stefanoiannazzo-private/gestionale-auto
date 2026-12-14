<?php

namespace App\Http\Controllers\Gestionale;

use App\Http\Controllers\Controller;
use App\Models\TenantSetting;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Impostazioni essenziali del tenant (permesso settings.manage). */
class SettingsController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('Gestionale/Settings/Edit', [
            'settings' => TenantSetting::current()->only(TenantSetting::EDITABLE),
            'logoUrl' => ($path = TenantSetting::current()->logo_path) ? route('site.logo', ['v' => substr(md5($path), 0, 8)]) : null,
            'siteUrl' => route('root'),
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
            'iban' => ['nullable', 'string', 'max:42', 'regex:/^[A-Za-z]{2}[0-9]{2}[A-Za-z0-9 ]{10,38}$/'],
            'opening_hours' => ['nullable', 'string', 'max:2000'],
            'about' => ['nullable', 'string', 'max:10000'],
            'show_negotiating_on_site' => ['boolean'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'privacy_text' => ['nullable', 'string', 'max:50000'],
            'cookie_text' => ['nullable', 'string', 'max:50000'],
        ], [
            'address_postal_code.regex' => 'Il CAP è composto da 5 cifre.',
            'phone.regex' => 'Numero di telefono non valido.',
            'whatsapp.regex' => 'Numero WhatsApp non valido.',
            'vat_number.regex' => 'Partita IVA non valida.',
            'iban.regex' => 'IBAN non valido: per esempio IT60 X054 2811 1010 0000 0123 456.',
        ]);
        if (! empty($data['iban'])) {
            $data['iban'] = strtoupper(str_replace(' ', '', $data['iban']));
        }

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

    /** Logo del sito: solo PNG, JPEG o WebP (tipo verificato sul contenuto, niente SVG). */
    public function logo(Request $request, TenantStorage $storage, AuditLogger $audit, TenantContext $context): RedirectResponse
    {
        $request->validate([
            'logo' => ['required', 'file', 'max:2048', 'mimetypes:image/png,image/jpeg,image/webp', 'dimensions:min_width=64,min_height=32,max_width=4000,max_height=4000'],
        ], [
            'logo.mimetypes' => 'Il logo deve essere un\'immagine PNG, JPEG o WebP.',
            'logo.max' => 'Il logo non può superare 2 MB.',
            'logo.dimensions' => 'Il logo deve misurare tra 64×32 e 4000×4000 pixel.',
        ]);

        $file = $request->file('logo');
        $info = @getimagesize($file->getRealPath());
        $ext = match ($info[2] ?? null) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };
        if ($ext === null) {
            throw ValidationException::withMessages(['logo' => 'Il file non è un\'immagine valida.']);
        }

        $settings = TenantSetting::current();
        $old = $settings->logo_path;
        $settings->forceFill(['logo_path' => $storage->put('site/logo-'.Str::random(12).'.'.$ext, file_get_contents($file->getRealPath()))])->save();
        if ($old && $storage->owns($old)) {
            $storage->disk()->delete($old);
        }
        $audit->log('tenant.logo_updated', $settings, [], $context->id());

        return back()->with('status', 'Logo aggiornato.');
    }

    public function removeLogo(TenantStorage $storage, AuditLogger $audit, TenantContext $context): RedirectResponse
    {
        $settings = TenantSetting::current();
        if ($settings->logo_path) {
            if ($storage->owns($settings->logo_path)) {
                $storage->disk()->delete($settings->logo_path);
            }
            $settings->forceFill(['logo_path' => null])->save();
            $audit->log('tenant.logo_removed', $settings, [], $context->id());
        }

        return back()->with('status', 'Logo rimosso: il sito mostra il nome testuale.');
    }
}
