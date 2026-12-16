<?php

namespace App\Http\Controllers\Gestionale;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\DocumentImport;
use App\Models\Inquiry;
use App\Models\Publication;
use App\Models\Sale;
use App\Models\StockEntry;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Costs\CostService;
use App\Services\Publishing\ChannelRegistry;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bacheca: ogni blocco è calcolato solo se l'utente ha il permesso della sezione;
 * i dati economici richiedono economics.view e non vengono mai inviati altrimenti.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, CostService $costs, ChannelRegistry $channels): Response
    {
        /** @var User $user */
        $user = $request->user();
        $can = fn (Permission $p) => $user->hasPermission($p);

        return Inertia::render('Gestionale/Dashboard', [
            'stock' => $can(Permission::VehiclesManage) ? $this->stock() : null,
            'oldest' => $can(Permission::VehiclesManage) ? $this->oldest() : null,
            'overdue' => $can(Permission::CostsManage) ? $this->overdue() : null,
            'inquiries' => $can(Permission::CustomersManage) ? $this->inquiries() : null,
            'appointmentsToConfirm' => $can(Permission::CustomersManage) ? Appointment::query()->where('status', 'requested')->count() : null,
            'publicationIssues' => $can(Permission::PublicationsManage) ? $this->publicationIssues($channels) : null,
            'imports' => $can(Permission::ImportsManage)
                ? DocumentImport::query()->whereIn('status', ['needs_review', 'failed'])->count()
                : null,
            'draftSales' => $can(Permission::SalesManage) ? Sale::query()->where('status', 'draft')->count() : null,
            'economics' => $can(Permission::EconomicsView) ? $this->economics($costs) : null,
        ]);
    }

    /** @return array<string, int> */
    private function stock(): array
    {
        $open = StockEntry::query()->where('editorial_status', '<>', 'archived');
        $counts = (clone $open)->select('commercial_status', DB::raw('count(*) as n'))->groupBy('commercial_status')->toBase()->pluck('n', 'commercial_status');

        return [
            'for_sale' => (int) ($counts['for_sale'] ?? 0),
            'negotiating' => (int) ($counts['negotiating'] ?? 0),
            'drafts' => (clone $open)->where('commercial_status', '<>', 'sold')->where('editorial_status', 'draft')->count(),
            'sold_month' => Sale::query()->where('status', 'confirmed')->whereBetween('sale_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])->count(),
            'on_site' => Publication::query()->where('channel', 'site')->where('state', 'published')->where('desired_state', 'published')->count(),
        ];
    }

    /** Veicoli disponibili da più tempo (giorni dall'acquisto o dall'inserimento). */
    private function oldest(): array
    {
        return StockEntry::query()->with(['vehicle.make', 'vehicle.model'])
            ->where('editorial_status', '<>', 'archived')->where('commercial_status', '<>', 'sold')
            ->orderByRaw('coalesce(purchase_date, date(created_at))')->orderBy('id')
            ->limit(5)->get()
            ->map(fn (StockEntry $e) => [
                'id' => $e->id,
                'title' => $e->displayTitle(),
                'days' => (int) ($e->purchase_date ?? $e->created_at)->startOfDay()->diffInDays(today()),
                'status' => $e->commercial_status->value,
                'status_label' => $e->commercial_status->label(),
            ])->all();
    }

    private function overdue(): array
    {
        $base = WorkOrder::query()->overdue();

        return [
            'count' => (clone $base)->count(),
            'items' => (clone $base)->with(['supplier', 'stockEntry.vehicle.make', 'stockEntry.vehicle.model'])
                ->orderBy('expected_release_on')->limit(5)->get()
                ->map(fn (WorkOrder $w) => [
                    'id' => $w->id,
                    'description' => $w->description,
                    'supplier' => $w->supplier?->company_name,
                    'vehicle_id' => $w->stock_entry_id,
                    'vehicle' => $w->stockEntry?->displayTitle(),
                    'days_late' => (int) $w->expected_release_on->diffInDays(today()),
                ])->all(),
        ];
    }

    private function inquiries(): array
    {
        return [
            'new' => Inquiry::query()->where('status', 'new')->count(),
            'items' => Inquiry::query()->latest('id')->limit(5)->get()
                ->map(fn (Inquiry $i) => [
                    'id' => $i->id,
                    'name' => $i->name,
                    'vehicle' => $i->vehicle_title,
                    'status' => $i->status,
                    'created_at' => $i->created_at?->toIso8601String(),
                ])->all(),
        ];
    }

    private function publicationIssues(ChannelRegistry $channels): array
    {
        // Errori e sincronizzazioni ferme da oltre 15 minuti (in attesa di nuovo tentativo o di un worker).
        $base = Publication::query()->where(fn ($q) => $q->where('state', 'error')
            ->orWhere(fn ($q) => $q->whereIn('state', ['pending_publish', 'pending_removal'])->where('updated_at', '<', now()->subMinutes(15))));

        return [
            'count' => (clone $base)->count(),
            'items' => (clone $base)->with(['stockEntry.vehicle.make', 'stockEntry.vehicle.model'])->latest('updated_at')->limit(5)->get()
                ->map(fn (Publication $p) => [
                    'id' => $p->id,
                    'vehicle_id' => $p->stock_entry_id,
                    'vehicle' => $p->stockEntry?->displayTitle(),
                    'channel' => $channels->get($p->channel)?->name() ?? $p->channel,
                    'state' => $p->state->value,
                    'state_label' => $p->state->label(),
                    'error' => $p->last_error,
                ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function economics(CostService $costs): array
    {
        $inStock = StockEntry::query()->where('editorial_status', '<>', 'archived')->where('commercial_status', '<>', 'sold')->get();
        $stockValue = 0;
        $missingPurchase = 0;
        foreach ($inStock as $e) {
            $s = $costs->summary($e);
            $stockValue += $s['gross_cost_cents'];
            $missingPurchase += $e->purchase_price_cents === null ? 1 : 0;
        }

        $sales = Sale::query()->with('stockEntry')->where('status', 'confirmed')
            ->whereBetween('sale_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])->get();
        $revenue = 0;
        $difference = 0;
        foreach ($sales as $sale) {
            $revenue += (int) $sale->final_price_cents;
            $difference += (int) $costs->summary($sale->stockEntry, (int) $sale->final_price_cents)['gross_difference_cents'];
        }

        return [
            'stock_cost' => Money::format($stockValue),
            'stock_count' => $inStock->count(),
            'missing_purchase' => $missingPurchase,
            'month_revenue' => Money::format($revenue),
            'month_difference' => $sales->isEmpty() ? null : Money::format($difference),
            'month_difference_negative' => $difference < 0,
            'month_sales' => $sales->count(),
        ];
    }
}
