<?php

namespace App\Http\Controllers\Gestionale;

use App\Http\Controllers\Controller;
use App\Models\ConditionReport;
use App\Models\StockEntry;
use App\Services\Audit\AuditLogger;
use App\Services\Contracts\ContractDocuments;
use App\Services\Contracts\ContractService;
use App\Services\Vehicles\DocumentService;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Stato d'uso del veicolo (permesso vehicles.manage): modulo, salvataggio e PDF. */
class ConditionReportController extends Controller
{
    public function __construct(
        private readonly ContractService $contracts,
        private readonly ContractDocuments $pdf,
        private readonly DocumentService $documents,
        private readonly TenantStorage $storage,
        private readonly AuditLogger $audit,
    ) {}

    public function edit(StockEntry $stockEntry): Response
    {
        $stockEntry->load(['vehicle.make', 'vehicle.model', 'conditionReport']);
        $v = $stockEntry->vehicle;
        $r = $stockEntry->conditionReport;
        $doc = $this->contracts->conditionReportDocument($stockEntry);

        return Inertia::render('Gestionale/Vehicles/ConditionReport', [
            'vehicle' => [
                'id' => $stockEntry->id,
                'title' => $stockEntry->displayTitle(),
                'make' => $v->make?->name,
                'model' => trim(implode(' ', array_filter([$v->model?->name, $v->version]))) ?: null,
                'fuel' => $v->fuel?->label(),
                'plate' => $v->plate,
                'km' => $stockEntry->mileage_km !== null ? number_format($stockEntry->mileage_km, 0, ',', '.') : null,
                'first_registration' => $v->registration_year ? ($v->registration_month ? sprintf('%02d/%d', $v->registration_month, $v->registration_year) : (string) $v->registration_year) : null,
            ],
            'report' => [
                'revision_due' => $r?->revision_due ?? '',
                'bodywork' => $r?->bodywork ?? '',
                'glass' => $r?->glass ?? '',
                'tyres' => $r?->tyres ?? '',
                'interior' => $r?->interior ?? '',
                'engine_grade' => $r?->engine_grade ?? '',
                'gearbox_grade' => $r?->gearbox_grade ?? '',
                'differential_grade' => $r?->differential_grade ?? '',
                'notes' => $r?->notes ?? '',
            ],
            'saved_at' => $r?->updated_at?->toIso8601String(),
            'works' => $this->pdf->worksFor($stockEntry),
            'pdf_url' => $doc ? route('gestionale.vehicles.condition.pdf', $stockEntry, false) : null,
        ]);
    }

    public function update(Request $request, StockEntry $stockEntry): RedirectResponse
    {
        $grade = ['nullable', Rule::in(ConditionReport::GRADES)];
        $text = ['nullable', 'string', 'max:500'];
        $data = $request->validate([
            'revision_due' => ['nullable', 'string', 'regex:/^(0[1-9]|1[0-2])\/\d{4}$/'],
            'bodywork' => $text,
            'glass' => $text,
            'tyres' => $text,
            'interior' => $text,
            'engine_grade' => $grade,
            'gearbox_grade' => $grade,
            'differential_grade' => $grade,
            'notes' => ['nullable', 'string', 'max:5000'],
        ], ['revision_due.regex' => 'Indica la scadenza come MM/AAAA, per esempio 03/2027.']);

        $this->contracts->saveConditionReport($stockEntry, $data, $request->user());

        return redirect()->route('gestionale.vehicles.condition.edit', $stockEntry)->with('status', 'Stato d\'uso salvato: il PDF è tra i documenti del veicolo.');
    }

    public function pdf(Request $request, StockEntry $stockEntry): StreamedResponse
    {
        $doc = $this->contracts->conditionReportDocument($stockEntry);
        $path = $doc ? $this->documents->pathFor($doc) : null;
        abort_if($path === null, 404);
        $this->audit->log('document.downloaded', $stockEntry, ['document_id' => $doc->id]);
        $disposition = $request->boolean('scarica') ? 'attachment' : 'inline';
        $name = str_replace(['"', '\\'], '', $doc->original_name);

        return $this->storage->disk()->response($path, $doc->original_name, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$name.'"; filename*=UTF-8\'\''.rawurlencode($doc->original_name),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
