<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Platform\SupportAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Avvio della modalità assistente dall'area superadmin. */
class SupportController extends Controller
{
    public function start(Request $request, Tenant $tenant, SupportAccess $support): Response
    {
        $data = $request->validate(['to' => ['nullable', 'string', 'max:500']]);
        $tenant->load('primaryDomain');

        try {
            $url = $support->issue($tenant, $request->user('platform'), $data['to'] ?? null, $request->getSchemeAndHttpHost().'/admin/tenants/'.$tenant->id, $request);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return Inertia::location($url);
    }
}
