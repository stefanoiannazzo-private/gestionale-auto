<?php

namespace App\Services\Site;

use App\Models\TenantSetting;
use App\Support\Tenancy\TenantContext;

/**
 * Dati del rivenditore mostrati sul sito, solo quelli inseriti nelle impostazioni: nessun
 * recapito, sede o orario inventato. Campi assenti = blocchi non mostrati.
 */
class SiteProfile
{
    public function __construct(private readonly TenantContext $context) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $s = TenantSetting::current();
        $tenant = $this->context->getOrFail();
        $digits = fn (?string $n) => $n ? preg_replace('/\D+/', '', $n) : null;
        $wa = $digits($s->whatsapp);
        if ($wa && ! str_starts_with((string) $s->whatsapp, '+') && ! str_starts_with($wa, '39')) {
            $wa = '39'.$wa; // numero italiano senza prefisso
        }
        $addressLine = trim(implode(', ', array_filter([
            $s->address_street,
            trim(implode(' ', array_filter([$s->address_postal_code, $s->address_city, $s->address_province ? '('.$s->address_province.')' : null]))),
        ])));

        return [
            'name' => $s->display_name ?: $tenant->name,
            'legal_name' => $s->legal_name,
            'vat_number' => $s->vat_number,
            'tagline' => $s->tagline,
            'about' => $s->about,
            'logo_url' => $s->logo_path ? route('site.logo', ['v' => substr(md5($s->logo_path), 0, 8)]) : null,
            'phone' => $s->phone,
            'phone_href' => $s->phone ? 'tel:'.preg_replace('/[^\d+]/', '', $s->phone) : null,
            'email' => $s->email,
            'whatsapp_href' => $wa ? 'https://wa.me/'.$wa : null,
            'address' => $addressLine !== '' ? $addressLine : null,
            'maps_href' => $addressLine !== '' ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($addressLine) : null,
            'opening_hours' => $s->opening_hours,
            'has_privacy' => filled($s->privacy_text),
            'has_cookie' => filled($s->cookie_text),
            'privacy_text' => $s->privacy_text,
            'cookie_text' => $s->cookie_text,
        ];
    }
}
