<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DomainType;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Gestione domini del tenant. La verifica di un dominio personalizzato è un atto
 * amministrativo del superadmin (dopo aver controllato DNS e HTTPS), non automatizzato (D-005).
 */
class DomainController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:253', 'regex:/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/i', 'unique:tenant_domains,host', Rule::notIn(config('platform.central_hosts'))],
            'type' => ['required', Rule::enum(DomainType::class)],
        ], ['host.regex' => 'Inserisci un nome host valido, senza protocollo né percorso.', 'host.not_in' => 'Questo host è riservato alla piattaforma.']);

        $type = DomainType::from($data['type']);
        $host = TenantDomain::normalizeHost($data['host']);

        if ($type === DomainType::PlatformSubdomain && ! str_ends_with($host, '.'.config('platform.base_domain'))) {
            return back()->withErrors(['host' => 'Un sottodominio della piattaforma deve terminare con .'.config('platform.base_domain')]);
        }

        $domain = new TenantDomain(['host' => $host, 'type' => $type, 'is_primary' => false]);
        if ($type === DomainType::PlatformSubdomain) {
            $domain->verified_at = now();
        }
        $tenant->domains()->save($domain);

        $this->audit->log('tenant.domain_added', $domain, ['host' => $host, 'type' => $type->value], $tenant->id);

        return back()->with('status', 'Dominio aggiunto.');
    }

    public function verify(Tenant $tenant, TenantDomain $domain): RedirectResponse
    {
        $domain->verified_at = now();
        $domain->save();
        $this->audit->log('tenant.domain_verified', $domain, ['host' => $domain->host], $tenant->id);

        return back()->with('status', 'Dominio segnato come verificato.');
    }

    public function makePrimary(Tenant $tenant, TenantDomain $domain): RedirectResponse
    {
        if (! $domain->isVerified()) {
            return back()->with('error', 'Solo un dominio verificato può essere principale.');
        }

        DB::transaction(function () use ($tenant, $domain) {
            $tenant->domains()->update(['is_primary' => false]);
            $domain->is_primary = true;
            $domain->save();
        });
        $this->audit->log('tenant.domain_primary', $domain, ['host' => $domain->host], $tenant->id);

        return back()->with('status', 'Dominio principale aggiornato.');
    }

    public function destroy(Tenant $tenant, TenantDomain $domain): RedirectResponse
    {
        if ($domain->is_primary) {
            return back()->with('error', 'Non puoi rimuovere il dominio principale: imposta prima un altro dominio principale.');
        }

        $host = $domain->host;
        $domain->delete();
        $this->audit->log('tenant.domain_removed', null, ['host' => $host], $tenant->id);

        return back()->with('status', 'Dominio rimosso.');
    }
}
