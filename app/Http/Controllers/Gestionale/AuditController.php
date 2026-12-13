<?php

namespace App\Http\Controllers\Gestionale;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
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

        return Inertia::render('Gestionale/Audit/Index', [
            'logs' => $logs->through(fn (AuditLog $a) => [
                'id' => $a->id,
                'created_at' => $a->created_at?->toIso8601String(),
                'action' => AuditLabels::label($a->action),
                'actor' => match ($a->actor_type) {
                    'user' => $names[$a->actor_id] ?? 'Utente #'.$a->actor_id,
                    'platform_admin' => 'COMETOWEB (piattaforma)',
                    default => 'Sistema',
                },
                'subject' => $a->subject_type === 'User' ? ($names[$a->subject_id] ?? null) : null,
                'ip' => $a->ip_address,
            ]),
        ]);
    }
}
