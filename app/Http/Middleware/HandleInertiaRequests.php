<?php

namespace App\Http\Middleware;

use App\Services\Platform\SupportAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * Versione degli asset: impronta del manifest di Vite. Non usa ASSET_URL (che in produzione
     * non cambia tra un rilascio e l'altro): così una nuova pubblicazione viene riconosciuta,
     * Inertia ricarica la pagina alla navigazione e il gestionale mostra l'avviso di aggiornamento.
     */
    public function version(Request $request): ?string
    {
        return self::assetVersion();
    }

    public static function assetVersion(): ?string
    {
        $manifest = public_path('build/manifest.json');

        return file_exists($manifest) ? hash_file('xxh128', $manifest) : null;
    }

    /**
     * Dati condivisi minimi e espliciti per area. Mai modelli interi.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $area = $request->attributes->get(ResolveTenantFromHost::AREA);
        $tenant = app(TenantContext::class)->get();

        $auth = null;
        if ($area === 'central' && ($admin = $request->user('platform'))) {
            $auth = ['name' => $admin->name, 'email' => $admin->email, 'kind' => 'platform'];
        } elseif ($area === 'tenant' && ($user = $request->user('web'))) {
            $auth = [
                'name' => $user->name,
                'email' => $user->email,
                'kind' => 'tenant',
                'role' => $user->role->value,
                'role_label' => $user->role->label(),
                // Solo per mostrare/nascondere elementi: ogni azione è comunque autorizzata sul server.
                'can' => array_map(fn ($p) => $p->value, $user->effectivePermissions()),
            ];
        }

        return [
            ...parent::share($request),
            'area' => $area,
            'appName' => config('app.name'),
            'tenant' => $area === 'tenant' && $tenant ? ['name' => $tenant->name] : null,
            'gestionalePath' => '/'.config('platform.gestionale_path'),
            'auth' => $auth,
            'support' => $area === 'tenant' && ($s = SupportAccess::current($request)) ? ['admin_name' => $s['admin_name']] : null,
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
                'error' => fn () => $request->session()->get('error'),
                'invitation_url' => fn () => $request->session()->get('invitation_url'),
                'access_link' => fn () => $request->session()->get('access_link'),
            ],
        ];
    }
}
