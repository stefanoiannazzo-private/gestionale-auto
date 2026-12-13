<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Registro eventi. Scritto solo tramite App\Services\Audit\AuditLogger.
 * Non usa TenantScope perché contiene anche eventi di piattaforma (tenant_id null);
 * la lettura lato tenant (Fase 2) dovrà filtrare esplicitamente per tenant.
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
