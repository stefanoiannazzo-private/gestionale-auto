<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Da usare su ogni modello con dati di un tenant.
 * - le query sono filtrate sul tenant del contesto (TenantScope, fail-closed);
 * - in creazione tenant_id viene preso dal contesto e non può essere diverso;
 * - tenant_id non può essere modificato dopo la creazione.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model) {
            $contextId = app(TenantContext::class)->id();

            if ($contextId === null) {
                throw MissingTenantContextException::make('creazione di '.$model->getTable());
            }

            if ($model->getAttribute('tenant_id') === null) {
                $model->setAttribute('tenant_id', $contextId);
            } elseif ((int) $model->getAttribute('tenant_id') !== $contextId) {
                throw new CrossTenantViolationException('tenant_id diverso dal contesto in creazione di '.$model->getTable());
            }
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('tenant_id')) {
                throw new CrossTenantViolationException('tenant_id non modificabile su '.$model->getTable());
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
