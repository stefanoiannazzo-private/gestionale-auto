<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Evento persistente scritto nella stessa transazione della modifica che lo genera.
 * Il dispatcher (outbox:dispatch) lo consegna dopo il commit e ritenta finché riesce:
 * un crash tra commit e accodamento non perde l'evento.
 *
 * Non usa lo scope di tenant: il dispatcher lavora su tutti i tenant e imposta il contesto
 * di ciascun evento prima di gestirlo. Ogni riga porta comunque tenant_id.
 */
class OutboxEvent extends Model
{
    protected $fillable = ['tenant_id', 'type', 'aggregate_type', 'aggregate_id', 'payload', 'available_at'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'available_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
