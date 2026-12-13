<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Limita ogni query al tenant del contesto. Senza contesto solleva un'eccezione:
 * l'accesso trasversale va dichiarato esplicitamente con withoutGlobalScope(TenantScope::class)
 * e consentito solo nei servizi di piattaforma.
 */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if (! $context->has()) {
            throw MissingTenantContextException::make($model->getTable());
        }

        $builder->where($model->qualifyColumn('tenant_id'), $context->id());
    }
}
