<?php

namespace App\Http\Controllers\Gestionale;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\StockEntry;
use App\Models\Supplier;
use App\Models\User;
use App\Support\AuditLabels;
use App\Support\Tenancy\TenantContext;
use Inertia\Inertia;
use Inertia\Response;

/** Registro attività del tenant (permesso audit.view). Filtrato esplicitamente per tenant. */
class AuditController extends Controller
{
    public function __invoke(TenantContext $context): Response
    {
        $logs = AuditLog::query()
            ->where('tenant_id', $context->idOrFail())
            ->latest('id')
            ->paginate(30);

        $userIds = $logs->getCollection()->where('actor_type', 'user')->pluck('actor_id')
            ->merge($logs->getCollection()->where('subject_type', 'User')->pluck('subject_id'))
            ->filter()->unique();
        $names = User::query()->whereKey($userIds)->pluck('name', 'id');
        $customers = Customer::query()->with('addresses')->whereKey($logs->getCollection()->where('subject_type', 'Customer')->pluck('subject_id'))->get()
            ->mapWithKeys(fn (Customer $c) => [$c->id => 'Cliente: '.$c->displayName()]);
        $suppliers = Supplier::query()->whereKey($logs->getCollection()->where('subject_type', 'Supplier')->pluck('subject_id'))
            ->pluck('company_name', 'id')->map(fn ($n) => 'Fornitore: '.$n);
        $vehicles = StockEntry::query()->with(['vehicle.make', 'vehicle.model'])->whereKey($logs->getCollection()->where('subject_type', 'StockEntry')->pluck('subject_id'))->get()
            ->mapWithKeys(fn (StockEntry $e) => [$e->id => 'Veicolo: '.$e->displayTitle()]);
        $sales = Sale::query()->with(['customer', 'stockEntry.vehicle.make', 'stockEntry.vehicle.model'])->whereKey($logs->getCollection()->where('subject_type', 'Sale')->pluck('subject_id'))->get()
            ->mapWithKeys(fn (Sale $s) => [$s->id => 'Pratica n. '.$s->id.' · '.$s->vehicleTitle()]);
        // Pratiche cancellate: il nome resta leggibile grazie alla voce di cancellazione.
        $missingSales = $logs->getCollection()->where('subject_type', 'Sale')->pluck('subject_id')->filter()->unique()->diff($sales->keys());
        if ($missingSales->isNotEmpty()) {
            AuditLog::query()->where('tenant_id', $context->idOrFail())->where('action', 'sale.deleted')->where('subject_type', 'Sale')
                ->whereIn('subject_id', $missingSales)->get()
                ->each(function (AuditLog $d) use ($sales) {
                    $sales[$d->subject_id] = 'Pratica n. '.$d->subject_id.' (cancellata) · '.($d->metadata['cliente'] ?? '—').' · '.($d->metadata['veicolo'] ?? '—');
                });
        }

        return Inertia::render('Gestionale/Audit/Index', [
            'logs' => $logs->through(fn (AuditLog $a) => [
                'id' => $a->id,
                'created_at' => $a->created_at?->toIso8601String(),
                'action' => AuditLabels::label($a->action),
                'actor' => match ($a->actor_type) {
                    'user' => ($names[$a->actor_id] ?? 'Utente #'.$a->actor_id).(isset($a->metadata['assistente']) ? ' · '.$a->metadata['assistente'] : ''),
                    'platform_admin' => 'COMETOWEB (piattaforma)',
                    default => 'Sistema',
                },
                'subject' => match ($a->subject_type) {
                    'User' => $names[$a->subject_id] ?? null,
                    'Customer' => $customers[$a->subject_id] ?? null,
                    'Supplier' => $suppliers[$a->subject_id] ?? null,
                    'StockEntry' => $vehicles[$a->subject_id] ?? null,
                    'Sale' => $sales[$a->subject_id] ?? null,
                    'DocumentImport' => 'Importazione n. '.$a->subject_id,
                    default => null,
                },
                'ip' => $a->ip_address,
            ]),
        ]);
    }
}
