<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Reports\PlatformStatsService;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Statistiche di mercato di tutti i rivenditori (sola lettura, solo superadmin). */
class PlatformStatsController extends Controller
{
    public function __invoke(Request $request, PlatformStatsService $stats): Response
    {
        [$from, $to, $preset] = ReportPeriod::fromRequest($request);
        $tenants = DB::table('tenants')->orderBy('name')->get(['id', 'name']);
        $tenant = filter_var($request->query('rivenditore'), FILTER_VALIDATE_INT) ?: null;
        $tenant = $tenants->contains('id', $tenant) ? $tenant : null;
        $type = in_array($request->query('tipo'), ['car', 'motorcycle'], true) ? $request->query('tipo') : null;

        return Inertia::render('Admin/Platform/Statistics', [
            'filters' => [
                'periodo' => $preset,
                'dal' => $from->toDateString(),
                'al' => $to->toDateString(),
                'rivenditore' => $tenant ? (string) $tenant : '',
                'tipo' => $type ?? '',
            ],
            'tenants' => $tenants,
            'stats' => $stats->build($from, $to, $tenant, $type),
        ]);
    }
}
