<?php

namespace App\Support\Presenters;

use App\Models\Document;
use App\Models\Sale;
use App\Support\Money;

/**
 * Riga di storico vendite condivisa da scheda cliente e scheda veicolo: stessa pratica,
 * stessi documenti (stessi record), nessuna copia.
 */
final class SalePresenter
{
    /** @return array<string, mixed> */
    public static function history(Sale $s, bool $canOpen, bool $showPrice): array
    {
        return [
            'id' => $s->id,
            'status' => $s->status->value,
            'status_label' => $s->status->label(),
            'sale_date' => $s->sale_date?->toDateString(),
            'final_price' => $showPrice ? Money::format($s->final_price_cents) : null,
            'customer' => ['id' => $s->customer_id, 'name' => $s->customerName()],
            'vehicle' => ['id' => $s->stock_entry_id, 'title' => $s->vehicleTitle(), 'plate' => $s->snapshot['vehicle']['plate'] ?? $s->stockEntry?->vehicle?->plate],
            'can_open' => $canOpen,
            'documents' => $s->documents->map(fn (Document $d) => [
                'id' => $d->id,
                'name' => $d->original_name,
                'description' => $d->description,
                'url' => $canOpen ? route('gestionale.sales.documents.show', [$s, $d], false) : null,
            ])->values(),
        ];
    }
}
