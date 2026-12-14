<?php

namespace App\Http\Controllers\Gestionale;

use App\Http\Controllers\Controller;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * App installabile (PWA): manifest con il nome del tenant, service worker e pagina offline.
 * Il service worker non salva mai le pagine né i dati: solo gli asset compilati e le icone.
 */
class PwaController extends Controller
{
    public const THEME = '#a63c32';

    public function manifest(TenantContext $context): Response
    {
        $base = '/'.trim(config('platform.gestionale_path'), '/');
        $name = $context->get()?->name ?? config('app.name');

        $manifest = [
            'id' => $base.'/',
            'name' => $name.' · Gestionale',
            'short_name' => Str::limit($name, 12, ''),
            'description' => 'Gestionale veicoli, clienti e vendite',
            'lang' => 'it',
            'start_url' => $base,
            'scope' => $base.'/',
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => '#fafafa',
            'theme_color' => self::THEME,
            'icons' => [
                ['src' => '/pwa/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/pwa/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/pwa/maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ];

        return response(json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            ->header('Content-Type', 'application/manifest+json')
            ->header('Cache-Control', 'no-cache');
    }

    public function serviceWorker(): Response
    {
        $base = '/'.trim(config('platform.gestionale_path'), '/');

        return response()->view('pwa.sw', ['offline' => $base.'/offline'])
            ->header('Content-Type', 'application/javascript; charset=utf-8')
            ->header('Cache-Control', 'no-cache, max-age=0')
            ->header('Expires', '0');
    }

    public function offline(TenantContext $context): Response
    {
        return response()->view('pwa.offline', ['name' => $context->get()?->name ?? config('app.name')]);
    }
}
