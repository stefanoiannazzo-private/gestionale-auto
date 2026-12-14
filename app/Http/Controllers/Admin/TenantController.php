<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DomainType;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Platform\InvitationService;
use App\Services\Platform\TenantProvisioner;
use App\Support\AuditLabels;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function index(): Response
    {
        $tenants = Tenant::query()
            ->with('primaryDomain')
            ->withCount(['domains'])
            ->orderBy('name')
            ->paginate(25)
            ->through(fn (Tenant $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'slug' => $t->slug,
                'status' => $t->status->value,
                'status_label' => $t->status->label(),
                'primary_host' => $t->primaryDomain?->host,
                'domains_count' => $t->domains_count,
                'created_at' => $t->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Tenants/Index', ['tenants' => $tenants]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Tenants/Create', [
            'baseDomain' => config('platform.base_domain'),
            'domainTypes' => collect(DomainType::cases())->map(fn ($c) => ['value' => $c->value, 'label' => $c->label()]),
        ]);
    }

    public function store(Request $request, TenantProvisioner $provisioner): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:63', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', 'unique:tenants,slug'],
            'domain_type' => ['required', Rule::enum(DomainType::class)],
            'host' => ['required', 'string', 'max:253', 'regex:/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/i', 'unique:tenant_domains,host', Rule::notIn(config('platform.central_hosts'))],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'slug.regex' => 'Usa solo lettere minuscole, numeri e trattini.',
            'host.regex' => 'Inserisci un nome host valido, senza protocollo né percorso.',
            'host.not_in' => 'Questo host è riservato alla piattaforma.',
        ]);

        $data['domain_type'] = DomainType::from($data['domain_type']);
        $data['host'] = strtolower($data['host']);

        if ($data['domain_type'] === DomainType::PlatformSubdomain && ! str_ends_with($data['host'], '.'.config('platform.base_domain'))) {
            return back()->withErrors(['host' => 'Un sottodominio della piattaforma deve terminare con .'.config('platform.base_domain')])->withInput();
        }

        $result = $provisioner->create($data, $request->user('platform'));

        return redirect()
            ->route('admin.tenants.show', $result['tenant'])
            ->with('status', 'Tenant creato. Verifica il dominio e attivalo quando pronto.')
            ->with('invitation_url', $result['invitation_url']);
    }

    public function show(Tenant $tenant, TenantContext $context): Response
    {
        $tenant->load('domains');

        // Accesso esplicito e minimo ai dati del tenant: solo gli amministratori (nome, email, stato).
        $admins = $context->run($tenant, fn () => User::query()->people()
            ->where('role', 'admin')
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'status'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'status' => $u->status->value, 'status_label' => $u->status->label()]));

        $audit = AuditLog::query()
            ->where('tenant_id', $tenant->id)
            ->latest('id')
            ->limit(20)
            ->get(['id', 'action', 'actor_type', 'created_at', 'metadata'])
            ->map(fn (AuditLog $a) => [
                'id' => $a->id,
                'action' => AuditLabels::label($a->action),
                'actor_type' => match ($a->actor_type) {
                    'user' => 'utente del tenant',
                    'platform_admin' => 'superadmin',
                    default => 'sistema',
                },
                'created_at' => $a->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Tenants/Show', [
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'status' => $tenant->status->value,
                'status_label' => $tenant->status->label(),
                'activated_at' => $tenant->activated_at?->toIso8601String(),
                'suspended_at' => $tenant->suspended_at?->toIso8601String(),
                'suspension_reason' => $tenant->suspension_reason,
            ],
            'domains' => $tenant->domains->sortByDesc('is_primary')->values()->map(fn ($d) => [
                'id' => $d->id,
                'host' => $d->host,
                'type' => $d->type->value,
                'type_label' => $d->type->label(),
                'is_primary' => $d->is_primary,
                'verified_at' => $d->verified_at?->toIso8601String(),
            ]),
            'admins' => $admins,
            'audit' => $audit,
            'domainTypes' => collect(DomainType::cases())->map(fn ($c) => ['value' => $c->value, 'label' => $c->label()]),
            'gestionalePath' => '/'.config('platform.gestionale_path'),
        ]);
    }

    public function activate(Tenant $tenant, TenantProvisioner $provisioner): RedirectResponse
    {
        try {
            $provisioner->activate($tenant);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Tenant attivato.');
    }

    public function suspend(Request $request, Tenant $tenant, TenantProvisioner $provisioner): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $withdrawn = $provisioner->suspend($tenant, $data['reason']);

        return back()->with('status', 'Tenant sospeso. Sessioni degli utenti chiuse e sito non più consultabile.'
            .($withdrawn > 0 ? " Ritiro avviato per {$withdrawn} annunci sui portali." : ''));
    }

    public function reissueInvitation(Request $request, Tenant $tenant, int $user, InvitationService $invitations, TenantContext $context): RedirectResponse
    {
        $target = $context->run($tenant, fn () => User::query()->where('role', 'admin')->findOrFail($user));

        if ($target->isActive()) {
            return back()->with('error', 'L\'utente ha già attivato l\'accesso: per una password dimenticata può usare «Password dimenticata» nella pagina di accesso.');
        }

        $url = $invitations->issue($tenant, $target, $request->user('platform')->getKey());
        app(AuditLogger::class)->log('tenant.admin_invitation_reissued', $target, [], $tenant->id);

        return back()->with('status', 'Nuovo link di attivazione generato. I link precedenti non sono più validi.')
            ->with('invitation_url', $url);
    }
}
