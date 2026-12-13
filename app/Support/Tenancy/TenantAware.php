<?php

namespace App\Support\Tenancy;

use App\Jobs\Middleware\WithTenantContext;

/**
 * Trait per i job che lavorano su dati di un tenant.
 *
 * Il tenant viene catturato esplicitamente alla creazione del job (dal contesto corrente,
 * fallendo se assente) e ripristinato dal middleware WithTenantContext all'esecuzione.
 * Il contesto viene sempre azzerato a fine job: nessun tenant "lasciato" dal job precedente.
 */
trait TenantAware
{
    public int $tenantId;

    /**
     * Se true il job viene eseguito anche quando il tenant è sospeso (es. ritiro annunci).
     */
    public bool $runWhenTenantSuspended = false;

    protected function captureTenant(): void
    {
        $this->tenantId = app(TenantContext::class)->idOrFail();
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new WithTenantContext];
    }
}
