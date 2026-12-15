<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DomainType;
use App\Enums\TenantStatus;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function index(Request $request): Response
    {
        $status = in_array($request->query('stato'), array_column(TenantStatus::cases(), 'value'), true) ? $request->query('stato') : null;
        $q = trim(mb_substr((string) $request->query('q', ''), 0, 100));

        $tenants = Tenant::query()
            ->with('primaryDomain')
            ->when($status, fn ($b) => $b->where('status', $status))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('slug', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        // Conteggi trasversali dichiarati: query dirette, sempre filtrate per rivenditore.
        $ids = $tenants->getCollection()->pluck('id');
        $count = fn (string $table, ?callable $where = null) => DB::table($table)->whereIn('tenant_id', $ids)
            ->when($where, $where)->groupBy('tenant_id')->pluck(DB::raw('count(*)'), 'tenant_id');
        $users = $count('users', fn ($b) => $b->where('is_support', false));
        $vehicles = $count('stock_entries');
        $customers = $count('customers');
        $sales = $count('sales');
        $admins = DB::table('users')->whereIn('tenant_id', $ids)->where('is_support', false)->where('role', 'admin')
            ->orderBy('id')->get(['tenant_id', 'name', 'email'])->groupBy('tenant_id');

        $tenants->through(fn (Tenant $t) => [
            'id' => $t->id,
            'name' => $t->name,
            'slug' => $t->slug,
            'status' => $t->status->value,
            'status_label' => $t->status->label(),
            'primary_host' => $t->primaryDomain?->host,
            'can_support' => $t->isActive() && $t->primaryDomain?->verified_at !== null,
            'admins' => ($admins[$t->id] ?? collect())->map(fn ($a) => ['name' => $a->name, 'email' => $a->email])->values(),
            'users' => (int) ($users[$t->id] ?? 0),
            'vehicles' => (int) ($vehicles[$t->id] ?? 0),
            'customers' => (int) ($customers[$t->id] ?? 0),
            'sales' => (int) ($sales[$t->id] ?? 0),
            'created_at' => $t->created_at?->toIso8601String(),
        ]);

        $byStatus = DB::table('tenants')->groupBy('status')->pluck(DB::raw('count(*)'), 'status');

        return Inertia::render('Admin/Tenants/Index', [
            'tenants' => $tenants,
            'filters' => ['stato' => $status ?? '', 'q' => $q],
            'statuses' => collect(TenantStatus::cases())->map(fn ($c) => ['value' => $c->value, 'label' => $c->label()]),
            'kpis' => [
                'total' => (int) $byStatus->sum(),
                'active' => (int) ($byStatus[TenantStatus::Active->value] ?? 0),
                'pending' => (int) ($byStatus[TenantStatus::Pending->value] ?? 0),
                'suspended' => (int) ($byStatus[TenantStatus::Suspended->value] ?? 0),
                'users' => DB::table('users')->whereNotNull('tenant_id')->where('is_support', false)->count(),
            ],
        ]);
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
