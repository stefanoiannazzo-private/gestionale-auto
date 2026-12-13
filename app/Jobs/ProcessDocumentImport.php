<?php

namespace App\Jobs;

use App\Models\DocumentImport;
use App\Services\Imports\DocumentImportService;
use App\Support\Tenancy\TenantAware;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Lettura in coda di un documento importato, nel contesto del suo tenant. */
class ProcessDocumentImport implements ShouldQueue
{
    use Queueable, TenantAware;

    public int $tries = 1; // un errore lascia l'importazione «non riuscita», ritentabile a mano

    public int $timeout = 180;

    public function __construct(public int $importId)
    {
        $this->captureTenant();
    }

    public function handle(DocumentImportService $service): void
    {
        $import = DocumentImport::query()->find($this->importId);
        if ($import !== null) {
            $service->process($import);
        }
    }
}
