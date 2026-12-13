<?php

namespace App\Http\Controllers\Gestionale;

use App\Http\Controllers\Controller;
use App\Models\Inquiry;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Richieste di contatto arrivate dal sito (permesso customers.manage). */
class InquiryController extends Controller
{
    private const NOTIFICATION_LABELS = [
        'pending' => 'Email in invio',
        'sent' => 'Email inviata',
        'skipped' => 'Email non inviata: manca l\'indirizzo nelle impostazioni',
        'failed' => 'Email non riuscita',
    ];

    public function index(Request $request): Response
    {
        $state = in_array($request->query('stato'), ['new', 'handled'], true) ? $request->query('stato') : null;

        $inquiries = Inquiry::query()
            ->with(['stockEntry.vehicle', 'handler'])
            ->when($state, fn ($q) => $q->where('status', $state))
            ->orderByRaw("status = 'new' desc")
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Inquiry $i) => [
                'id' => $i->id,
                'name' => $i->name,
                'email' => $i->email,
                'phone' => $i->phone,
                'message' => $i->message,
                'vehicle_title' => $i->vehicle_title,
                'vehicle_id' => $i->stock_entry_id,
                'status' => $i->status,
                'notification' => self::NOTIFICATION_LABELS[$i->notification_status] ?? $i->notification_status,
                'notification_failed' => in_array($i->notification_status, ['failed', 'skipped'], true),
                'created_at' => $i->created_at?->toIso8601String(),
                'handled_at' => $i->handled_at?->toIso8601String(),
                'handled_by' => $i->handler?->name,
            ]);

        return Inertia::render('Gestionale/Inquiries/Index', [
            'inquiries' => $inquiries,
            'filters' => ['stato' => $state],
            'newCount' => Inquiry::query()->where('status', 'new')->count(),
        ]);
    }

    public function handle(Request $request, Inquiry $inquiry, AuditLogger $audit, TenantContext $context): RedirectResponse
    {
        $reopen = $request->boolean('reopen');
        $inquiry->forceFill($reopen
            ? ['status' => 'new', 'handled_by' => null, 'handled_at' => null]
            : ['status' => 'handled', 'handled_by' => $request->user()->id, 'handled_at' => now()])->save();
        $audit->log($reopen ? 'inquiry.reopened' : 'inquiry.handled', $inquiry, [], $context->id());

        return back()->with('status', $reopen ? 'Richiesta riaperta.' : 'Richiesta segnata come gestita.');
    }
}
