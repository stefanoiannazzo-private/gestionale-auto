<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CommercialStatus;
use App\Enums\EditorialStatus;
use App\Enums\SaleStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Support\AuditLabels;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Vista di piattaforma: il superadmin consulta i dati di tutti i rivenditori.
 * Solo lettura e accesso trasversale dichiarato (query dirette sulle tabelle, sempre con la
 * colonna del rivenditore). Per lavorare su un dato si entra in modalità assistente.
 */
class PlatformDataController extends Controller
{
    private const PER_PAGE = 30;

    private const SUBJECTS = [
        'User' => 'Utente', 'Tenant' => 'Rivenditore', 'Customer' => 'Cliente', 'Supplier' => 'Fornitore',
        'StockEntry' => 'Veicolo', 'Sale' => 'Pratica', 'WorkOrder' => 'Lavorazione', 'CostEntry' => 'Spesa',
        'Publication' => 'Pubblicazione', 'DocumentImport' => 'Importazione', 'BusinessCost' => 'Costo aziendale',
    ];

    public function overview(): Response
    {
        $monthStart = now()->startOfMonth()->toDateString();
        $count = fn (string $table, ?callable $where = null) => DB::table($table)
            ->when($where, $where)->groupBy('tenant_id')->pluck(DB::raw('count(*)'), 'tenant_id');

        $inStock = $count('stock_entries', fn ($q) => $q->whereIn('commercial_status', [CommercialStatus::ForSale->value, CommercialStatus::Negotiating->value])->where('editorial_status', '!=', EditorialStatus::Archived->value));
        $customers = $count('customers', fn ($q) => $q->whereNull('archived_at'));
        $users = $count('users', fn ($q) => $q->where('is_support', false));
        $soldMonth = $count('sales', fn ($q) => $q->where('status', SaleStatus::Confirmed->value)->where('sale_date', '>=', $monthStart));
        $revenueMonth = DB::table('sales')->where('status', SaleStatus::Confirmed->value)->where('sale_date', '>=', $monthStart)
            ->groupBy('tenant_id')->pluck(DB::raw('sum(final_price_cents)'), 'tenant_id');
        $lastActivity = DB::table('audit_logs')->whereNotNull('tenant_id')->groupBy('tenant_id')->pluck(DB::raw('max(created_at)'), 'tenant_id');

        $rows = DB::table('tenants')->orderBy('name')->get(['id', 'name', 'status'])->map(fn ($t) => [
            'id' => $t->id,
            'name' => $t->name,
            'status' => $t->status,
            'in_stock' => (int) ($inStock[$t->id] ?? 0),
            'customers' => (int) ($customers[$t->id] ?? 0),
            'users' => (int) ($users[$t->id] ?? 0),
            'sold_month' => (int) ($soldMonth[$t->id] ?? 0),
            'revenue_month' => Money::format((int) ($revenueMonth[$t->id] ?? 0)),
            'last_activity' => isset($lastActivity[$t->id]) ? (string) $lastActivity[$t->id] : null,
        ]);

        return Inertia::render('Admin/Platform/Overview', [
            'rows' => $rows,
            'totals' => [
                'tenants' => $rows->count(),
                'in_stock' => $rows->sum('in_stock'),
                'customers' => $rows->sum('customers'),
                'sold_month' => $rows->sum('sold_month'),
                'revenue_month' => Money::format((int) $revenueMonth->sum()),
            ],
        ]);
    }

    public function vehicles(Request $request): Response
    {
        [$q, $tenant] = $this->filters($request);
        $page = DB::table('stock_entries as se')
            ->join('tenants as t', 't.id', '=', 'se.tenant_id')
            ->join('vehicles as v', fn ($j) => $j->on('v.id', '=', 'se.vehicle_id')->on('v.tenant_id', '=', 'se.tenant_id'))
            ->leftJoin('vehicle_makes as mk', 'mk.id', '=', 'v.make_id')
            ->leftJoin('vehicle_models as md', 'md.id', '=', 'v.model_id')
            ->when($tenant, fn ($b) => $b->where('se.tenant_id', $tenant))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $this->like($w, ['se.title', 'v.plate', 'v.vin', 'mk.name', 'md.name'], $q)))
            ->when(in_array($request->query('stato'), array_column(CommercialStatus::cases(), 'value'), true), fn ($b) => $b->where('se.commercial_status', $request->query('stato')))
            ->orderByDesc('se.id')
            ->select(['se.id', 'se.tenant_id', 't.name as tenant', 'se.title', 'mk.name as make', 'md.name as model', 'v.plate', 'se.commercial_status', 'se.editorial_status', 'se.base_price_cents', 'se.created_at'])
            ->paginate(self::PER_PAGE)->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'tenant_id' => $r->tenant_id,
                'tenant' => $r->tenant,
                'title' => $r->title ?: trim($r->make.' '.$r->model) ?: 'Veicolo senza titolo',
                'plate' => $r->plate,
                'status' => $r->commercial_status,
                'status_label' => CommercialStatus::from($r->commercial_status)->label(),
                'editorial_label' => EditorialStatus::from($r->editorial_status)->label(),
                'price' => Money::format($r->base_price_cents),
                'created_at' => $r->created_at,
                'path' => '/'.config('platform.gestionale_path').'/veicoli/'.$r->id,
            ]);

        return $this->list('vehicles', 'Veicoli di tutti i rivenditori', $page, $request, [
            'statuses' => collect(CommercialStatus::cases())->map(fn ($c) => ['value' => $c->value, 'label' => $c->label()]),
        ]);
    }

    public function customers(Request $request): Response
    {
        [$q, $tenant] = $this->filters($request);
        $page = DB::table('customers as c')
            ->join('tenants as t', 't.id', '=', 'c.tenant_id')
            ->when($tenant, fn ($b) => $b->where('c.tenant_id', $tenant))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $this->like($w, ['c.first_name', 'c.last_name', 'c.company_name', 'c.email', 'c.phone', 'c.tax_code', 'c.vat_number'], $q)))
            ->orderByDesc('c.id')
            ->select(['c.id', 'c.tenant_id', 't.name as tenant', 'c.kind', 'c.first_name', 'c.last_name', 'c.company_name', 'c.email', 'c.phone', 'c.archived_at', 'c.created_at'])
            ->paginate(self::PER_PAGE)->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'tenant_id' => $r->tenant_id,
                'tenant' => $r->tenant,
                'name' => $r->kind === 'company' ? (string) $r->company_name : trim($r->last_name.' '.$r->first_name),
                'kind_label' => $r->kind === 'company' ? 'Azienda' : 'Privato',
                'email' => $r->email,
                'phone' => $r->phone,
                'archived' => $r->archived_at !== null,
                'created_at' => $r->created_at,
                'path' => '/'.config('platform.gestionale_path').'/clienti/'.$r->id,
            ]);

        return $this->list('customers', 'Clienti di tutti i rivenditori', $page, $request);
    }

    public function sales(Request $request): Response
    {
        [$q, $tenant] = $this->filters($request);
        $page = DB::table('sales as s')
            ->join('tenants as t', 't.id', '=', 's.tenant_id')
            ->leftJoin('customers as c', fn ($j) => $j->on('c.id', '=', 's.customer_id')->on('c.tenant_id', '=', 's.tenant_id'))
            ->leftJoin('stock_entries as se', fn ($j) => $j->on('se.id', '=', 's.stock_entry_id')->on('se.tenant_id', '=', 's.tenant_id'))
            ->when($tenant, fn ($b) => $b->where('s.tenant_id', $tenant))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $this->like($w, ['c.first_name', 'c.last_name', 'c.company_name', 'se.title'], $q)->orWhere('s.id', ctype_digit($q) ? (int) $q : 0)))
            ->when(in_array($request->query('stato'), array_column(SaleStatus::cases(), 'value'), true), fn ($b) => $b->where('s.status', $request->query('stato')))
            ->orderByDesc('s.id')
            ->select(['s.id', 's.tenant_id', 't.name as tenant', 's.status', 's.sale_date', 's.final_price_cents', 's.snapshot', 'c.kind', 'c.first_name', 'c.last_name', 'c.company_name', 'se.title'])
            ->paginate(self::PER_PAGE)->withQueryString()
            ->through(function ($r) {
                $snap = json_decode((string) $r->snapshot, true) ?: [];

                return [
                    'id' => $r->id,
                    'tenant_id' => $r->tenant_id,
                    'tenant' => $r->tenant,
                    'status' => $r->status,
                    'status_label' => SaleStatus::from($r->status)->label(),
                    'date' => $r->sale_date,
                    'price' => Money::format($r->final_price_cents),
                    'customer' => $snap['customer']['name'] ?? ($r->kind === 'company' ? $r->company_name : trim($r->last_name.' '.$r->first_name)),
                    'vehicle' => $snap['vehicle']['title'] ?? $r->title,
                    'path' => '/'.config('platform.gestionale_path').'/pratiche/'.$r->id,
                ];
            });

        return $this->list('sales', 'Pratiche di vendita di tutti i rivenditori', $page, $request, [
            'statuses' => collect(SaleStatus::cases())->map(fn ($c) => ['value' => $c->value, 'label' => $c->label()]),
        ]);
    }

    public function contracts(Request $request): Response
    {
        [$q, $tenant] = $this->filters($request);
        $stato = $request->query('stato');
        $page = DB::table('contracts as k')
            ->join('tenants as t', 't.id', '=', 'k.tenant_id')
            ->join('sales as s', fn ($j) => $j->on('s.id', '=', 'k.sale_id')->on('s.tenant_id', '=', 'k.tenant_id'))
            ->leftJoin('customers as c', fn ($j) => $j->on('c.id', '=', 's.customer_id')->on('c.tenant_id', '=', 's.tenant_id'))
            ->leftJoin('stock_entries as se', fn ($j) => $j->on('se.id', '=', 's.stock_entry_id')->on('se.tenant_id', '=', 's.tenant_id'))
            ->when($tenant, fn ($b) => $b->where('k.tenant_id', $tenant))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $this->like($w, ['c.first_name', 'c.last_name', 'c.company_name', 'se.title'], $q)->orWhere('s.id', ctype_digit($q) ? (int) $q : 0)))
            ->when($stato === 'firmato', fn ($b) => $b->whereNotNull('k.signed_at'))
            ->when($stato === 'da_firmare', fn ($b) => $b->whereNull('k.signed_at'))
            ->orderByDesc('k.id')
            ->select(['k.id', 'k.tenant_id', 't.name as tenant', 'k.sale_id', 'k.total_cents', 'k.generated_at', 'k.signed_at', 's.snapshot', 'c.kind', 'c.first_name', 'c.last_name', 'c.company_name', 'se.title'])
            ->paginate(self::PER_PAGE)->withQueryString()
            ->through(function ($r) {
                $snap = json_decode((string) $r->snapshot, true) ?: [];

                return [
                    'id' => $r->id,
                    'tenant_id' => $r->tenant_id,
                    'tenant' => $r->tenant,
                    'sale_id' => $r->sale_id,
                    'customer' => $snap['customer']['name'] ?? ($r->kind === 'company' ? $r->company_name : trim($r->last_name.' '.$r->first_name)),
                    'vehicle' => $snap['vehicle']['title'] ?? $r->title,
                    'total' => Money::format($r->total_cents),
                    'generated_at' => $r->generated_at,
                    'signed_at' => $r->signed_at,
                    'path' => '/'.config('platform.gestionale_path').'/pratiche/'.$r->sale_id,
                ];
            });

        return $this->list('contracts', 'Contratti di tutti i rivenditori', $page, $request, [
            'statuses' => [['value' => 'da_firmare', 'label' => 'Da firmare'], ['value' => 'firmato', 'label' => 'Firmato']],
        ]);
    }

    public function suppliers(Request $request): Response
    {
        [$q, $tenant] = $this->filters($request);
        $works = DB::table('work_orders')->select('supplier_id', DB::raw('count(*) as works'))->groupBy('supplier_id');
        $page = DB::table('suppliers as f')
            ->join('tenants as t', 't.id', '=', 'f.tenant_id')
            ->leftJoinSub($works, 'w', 'w.supplier_id', '=', 'f.id')
            ->when($tenant, fn ($b) => $b->where('f.tenant_id', $tenant))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $this->like($w, ['f.company_name', 'f.city', 'f.email', 'f.phone', 'f.vat_number'], $q)))
            ->orderByDesc('f.id')
            ->select(['f.id', 'f.tenant_id', 't.name as tenant', 'f.company_name', 'f.city', 'f.province', 'f.email', 'f.phone', 'f.archived_at', 'f.created_at', 'w.works'])
            ->paginate(self::PER_PAGE)->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'tenant_id' => $r->tenant_id,
                'tenant' => $r->tenant,
                'name' => $r->company_name,
                'city' => trim($r->city.($r->province ? ' ('.$r->province.')' : '')) ?: null,
                'email' => $r->email,
                'phone' => $r->phone,
                'works' => (int) $r->works,
                'archived' => $r->archived_at !== null,
                'created_at' => $r->created_at,
                'path' => '/'.config('platform.gestionale_path').'/fornitori/'.$r->id,
            ]);

        return $this->list('suppliers', 'Fornitori di tutti i rivenditori', $page, $request);
    }

    public function works(Request $request): Response
    {
        [$q, $tenant] = $this->filters($request);
        $page = DB::table('work_orders as w')
            ->join('tenants as t', 't.id', '=', 'w.tenant_id')
            ->join('stock_entries as se', fn ($j) => $j->on('se.id', '=', 'w.stock_entry_id')->on('se.tenant_id', '=', 'w.tenant_id'))
            ->join('vehicles as v', fn ($j) => $j->on('v.id', '=', 'se.vehicle_id')->on('v.tenant_id', '=', 'se.tenant_id'))
            ->leftJoin('suppliers as f', fn ($j) => $j->on('f.id', '=', 'w.supplier_id')->on('f.tenant_id', '=', 'w.tenant_id'))
            ->leftJoin('cost_entries as ce', fn ($j) => $j->on('ce.work_order_id', '=', 'w.id')->on('ce.tenant_id', '=', 'w.tenant_id'))
            ->when($tenant, fn ($b) => $b->where('w.tenant_id', $tenant))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $this->like($w, ['w.description', 'se.title', 'v.plate', 'f.company_name'], $q)))
            ->when(in_array($request->query('stato'), array_column(WorkOrderStatus::cases(), 'value'), true), fn ($b) => $b->where('w.status', $request->query('stato')))
            ->orderByDesc('w.id')
            ->select(['w.id', 'w.tenant_id', 't.name as tenant', 'w.stock_entry_id', 'w.description', 'w.status', 'w.assigned_on', 'w.expected_release_on', 'se.title', 'v.plate', 'f.company_name as supplier', 'ce.total_cents'])
            ->paginate(self::PER_PAGE)->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'tenant_id' => $r->tenant_id,
                'tenant' => $r->tenant,
                'description' => $r->description,
                'status' => $r->status,
                'status_label' => WorkOrderStatus::from($r->status)->label(),
                'vehicle' => $r->title ?: 'Veicolo n. '.$r->stock_entry_id,
                'plate' => $r->plate,
                'supplier' => $r->supplier,
                'expected' => $r->expected_release_on,
                'cost' => $r->total_cents !== null ? Money::format($r->total_cents) : null,
                'path' => '/'.config('platform.gestionale_path').'/veicoli/'.$r->stock_entry_id,
            ]);

        return $this->list('works', 'Lavorazioni di tutti i rivenditori', $page, $request, [
            'statuses' => WorkOrderStatus::options(),
        ]);
    }

    public function users(Request $request): Response
    {
        [$q, $tenant] = $this->filters($request);
        $page = DB::table('users as u')
            ->join('tenants as t', 't.id', '=', 'u.tenant_id')
            ->where('u.is_support', false)
            ->when($tenant, fn ($b) => $b->where('u.tenant_id', $tenant))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $this->like($w, ['u.name', 'u.email'], $q)))
            ->when(in_array($request->query('stato'), array_column(UserStatus::cases(), 'value'), true), fn ($b) => $b->where('u.status', $request->query('stato')))
            ->orderBy('t.name')->orderBy('u.name')
            ->select(['u.id', 'u.tenant_id', 't.name as tenant', 'u.name', 'u.email', 'u.role', 'u.status', 'u.last_login_at'])
            ->paginate(self::PER_PAGE)->withQueryString()
            ->through(fn ($r) => [
                'id' => $r->id,
                'tenant_id' => $r->tenant_id,
                'tenant' => $r->tenant,
                'name' => $r->name,
                'email' => $r->email,
                'role_label' => UserRole::tryFrom($r->role)?->label() ?? $r->role,
                'status' => $r->status,
                'status_label' => UserStatus::tryFrom($r->status)?->label() ?? $r->status,
                'last_login_at' => $r->last_login_at,
                'path' => '/'.config('platform.gestionale_path').'/utenti/'.$r->id,
            ]);

        return $this->list('users', 'Utenti di tutti i rivenditori', $page, $request, [
            'statuses' => collect(UserStatus::cases())->map(fn ($c) => ['value' => $c->value, 'label' => $c->label()]),
        ]);
    }

    public function audit(Request $request): Response
    {
        [$q, $tenant] = $this->filters($request);
        $page = DB::table('audit_logs as a')
            ->leftJoin('tenants as t', 't.id', '=', 'a.tenant_id')
            ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'a.actor_id')->where('a.actor_type', 'user'))
            ->leftJoin('platform_admins as p', fn ($j) => $j->on('p.id', '=', 'a.actor_id')->where('a.actor_type', 'platform_admin'))
            ->when($tenant, fn ($b) => $b->where('a.tenant_id', $tenant))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $this->like($w, ['a.action', 'u.name', 'p.name'], $q)))
            ->when($request->query('solo') === 'assistenza', fn ($b) => $b->where(fn ($w) => $w->where('a.action', 'like', 'support.%')->orWhere('u.is_support', true)))
            ->orderByDesc('a.id')
            ->select(['a.id', 'a.tenant_id', 't.name as tenant', 'a.action', 'a.actor_type', 'u.name as user_name', 'p.name as admin_name', 'a.metadata', 'a.subject_type', 'a.subject_id', 'a.ip_address', 'a.created_at'])
            ->paginate(self::PER_PAGE)->withQueryString()
            ->through(function ($r) {
                $meta = json_decode((string) $r->metadata, true) ?: [];

                return [
                    'id' => $r->id,
                    'tenant_id' => $r->tenant_id,
                    'tenant' => $r->tenant ?? 'Piattaforma',
                    'action' => AuditLabels::label($r->action),
                    'support' => str_starts_with($r->action, 'support.') || isset($meta['assistente']),
                    'actor' => match ($r->actor_type) {
                        'user' => ($r->user_name ?? 'Utente').(isset($meta['assistente']) ? ' · '.$meta['assistente'] : ''),
                        'platform_admin' => ($r->admin_name ?? 'Superadmin').' (superadmin)',
                        default => 'Sistema',
                    },
                    'subject' => $r->subject_type ? (self::SUBJECTS[$r->subject_type] ?? $r->subject_type).' n. '.$r->subject_id : null,
                    'ip' => $r->ip_address,
                    'created_at' => $r->created_at,
                ];
            });

        return $this->list('audit', 'Registro attività di tutta la piattaforma', $page, $request);
    }

    /** @return array{0: string, 1: int|null} */
    private function filters(Request $request): array
    {
        $q = trim(mb_substr((string) $request->query('q', ''), 0, 100));
        $tenant = filter_var($request->query('rivenditore'), FILTER_VALIDATE_INT) ?: null;

        return [$q, $tenant];
    }

    /** @param list<string> $columns */
    private function like(Builder $w, array $columns, string $q): Builder
    {
        $term = '%'.addcslashes($q, '%_\\').'%';
        foreach ($columns as $i => $col) {
            $i === 0 ? $w->where($col, 'like', $term) : $w->orWhere($col, 'like', $term);
        }

        return $w;
    }

    private function list(string $kind, string $title, $page, Request $request, array $extra = []): Response
    {
        return Inertia::render('Admin/Platform/List', [
            'kind' => $kind,
            'title' => $title,
            'page' => $page,
            'filters' => ['q' => $request->query('q', ''), 'rivenditore' => $request->query('rivenditore', ''), 'stato' => $request->query('stato', ''), 'solo' => $request->query('solo', '')],
            'tenants' => DB::table('tenants')->orderBy('name')->get(['id', 'name']),
            ...$extra,
        ]);
    }
}
