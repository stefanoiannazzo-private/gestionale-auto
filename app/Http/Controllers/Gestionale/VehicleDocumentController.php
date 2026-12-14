<?php

namespace App\Http\Controllers\Gestionale;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\StockEntry;
use App\Services\Audit\AuditLogger;
use App\Services\Vehicles\DocumentService;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Documenti privati d'acquisto (permessi vehicles.manage + economics.view): contengono
 * prezzo e controparte, quindi seguono la stessa regola del prezzo d'acquisto.
 */
class VehicleDocumentController extends Controller
{
    public function __construct(
        private readonly DocumentService $documents,
        private readonly TenantStorage $storage,
        private readonly AuditLogger $audit,
    ) {}

    public function store(Request $request, StockEntry $stockEntry): RedirectResponse
    {
        $data = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => [
                'file',
                'mimetypes:'.implode(',', config('vehicles.documents.mimes')),
                'max:'.config('vehicles.documents.max_kb'),
            ],
            'description' => ['nullable', 'string', 'max:255'],
        ], [
            'files.required' => 'Scegli almeno un file.',
            'files.*.mimetypes' => 'Formato non ammesso: carica PDF, JPEG o PNG.',
            'files.*.max' => 'Il file supera la dimensione massima consentita.',
        ]);

        foreach ($request->file('files') as $file) {
            $this->documents->upload($stockEntry, $file, $data['description'] ?? null, $request->user());
        }

        return back()->with('status', count($data['files']) === 1 ? 'Documento caricato.' : 'Documenti caricati.');
    }

    public function show(StockEntry $stockEntry, Document $document): StreamedResponse
    {
        $path = $this->documents->pathFor($document);
        abort_if($path === null, 404);
        $this->audit->log('document.downloaded', $stockEntry, ['document_id' => $document->id]);

        return $this->storage->disk()->download($path, $document->original_name, [
            'Content-Type' => $document->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(StockEntry $stockEntry, Document $document): RedirectResponse
    {
        if ($document->category->isManaged()) {
            return back()->with('error', 'Il PDF dello stato d\'uso si aggiorna salvando di nuovo lo stato d\'uso.');
        }
        $this->documents->delete($stockEntry, $document);

        return back()->with('status', 'Documento eliminato.');
    }
}
