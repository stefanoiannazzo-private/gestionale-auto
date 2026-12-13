<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Closure;

/**
 * Contesto tenant corrente (richiesta HTTP, job, comando).
 *
 * Registrato come istanza "scoped": viene azzerato tra una richiesta e l'altra e tra
 * un job e l'altro. Il valore viene impostato solo da ResolveTenantFromHost (HTTP),
 * WithTenantContext (job) o TenantContext::run() (comandi e servizi di piattaforma).
 */
class TenantContext
{
    private ?Tenant $tenant = null;

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function clear(): void
    {
        $this->tenant = null;
    }

    public function has(): bool
    {
        return $this->tenant !== null;
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->getKey();
    }

    public function getOrFail(): Tenant
    {
        return $this->tenant ?? throw MissingTenantContextException::make();
    }

    public function idOrFail(): int
    {
        return $this->getOrFail()->getKey();
    }

    /**
     * Esegue $callback nel contesto di $tenant e ripristina sempre il contesto precedente.
     *
     * @template T
     *
     * @param  Closure(Tenant): T  $callback
     * @return T
     */
    public function run(Tenant $tenant, Closure $callback): mixed
    {
        $previous = $this->tenant;
        $this->tenant = $tenant;

        try {
            return $callback($tenant);
        } finally {
            $this->tenant = $previous;
        }
    }
}
