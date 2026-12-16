<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prodotto di un fornitore: inserito a mano o ricavato dalle fatture confermate. Il prezzo è
 * l'ultimo prezzo unitario netto pagato (senza IVA), in centesimi.
 */
class SupplierProduct extends Model
{
    use BelongsToTenant;

    protected $fillable = ['code', 'description', 'unit', 'last_price_cents', 'last_vat_rate_bp', 'notes'];

    protected function casts(): array
    {
        return [
            'last_price_cents' => 'integer',
            'last_vat_rate_bp' => 'integer',
            'last_purchased_on' => 'date',
            'times_purchased' => 'integer',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** Chiave anti-doppione: il codice articolo se c'è, altrimenti la descrizione. */
    public static function matchKey(?string $code, string $description): string
    {
        $c = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $code)) ?? '';
        if ($c !== '') {
            return 'C:'.mb_substr($c, 0, 100);
        }

        return 'D:'.mb_substr(trim(preg_replace('/\s+/u', ' ', mb_strtoupper($description)) ?? ''), 0, 100);
    }
}
