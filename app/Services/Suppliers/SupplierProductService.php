<?php

namespace App\Services\Suppliers;

use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lista prodotti per fornitore. Un prodotto si riconosce dal codice articolo (o dalla descrizione,
 * se manca): la stessa riga in più fatture aggiorna l'ultimo prezzo invece di creare un doppione.
 */
class SupplierProductService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{code: ?string, description: string, unit: ?string, last_price_cents: ?int, last_vat_rate_bp: ?int, notes: ?string} $data */
    public function save(Supplier $supplier, ?SupplierProduct $product, array $data, User $by): SupplierProduct
    {
        return DB::transaction(function () use ($supplier, $product, $data, $by) {
            $key = SupplierProduct::matchKey($data['code'] ?? null, $data['description']);
            $clash = SupplierProduct::query()->where('supplier_id', $supplier->id)->where('match_key', $key)
                ->when($product, fn ($q) => $q->whereKeyNot($product->id))->exists();
            if ($clash) {
                throw ValidationException::withMessages(['code' => 'Questo prodotto è già nella lista del fornitore.']);
            }
            $isNew = $product === null;
            $product ??= new SupplierProduct;
            $product->fill($data);
            $product->match_key = $key;
            if ($isNew) {
                $product->supplier_id = $supplier->id;
                $product->source = 'manual';
                $product->created_by = $by->id;
            }
            $product->save();
            $this->audit->log($isNew ? 'supplier_product.created' : 'supplier_product.updated', $supplier, ['product_id' => $product->id]);

            return $product;
        });
    }

    public function delete(Supplier $supplier, SupplierProduct $product): void
    {
        $product->delete();
        $this->audit->log('supplier_product.deleted', $supplier, ['product_id' => $product->id, 'description' => $product->description]);
    }

    /**
     * Aggiorna la lista con una riga di fattura: crea il prodotto o ne aggiorna l'ultimo prezzo.
     * Una fattura più vecchia dell'ultimo acquisto noto non cambia il prezzo.
     *
     * @param  array<string, mixed>  $line
     * @return bool true se il prodotto è nuovo
     */
    public function recordPurchase(Supplier $supplier, array $line, ?string $date, User $by): bool
    {
        $key = SupplierProduct::matchKey($line['code'] ?? null, (string) $line['description']);
        $product = SupplierProduct::query()->where('supplier_id', $supplier->id)->where('match_key', $key)->lockForUpdate()->first();
        $isNew = $product === null;
        if ($isNew) {
            $product = new SupplierProduct;
            $product->supplier_id = $supplier->id;
            $product->match_key = $key;
            $product->source = 'invoice';
            $product->created_by = $by->id;
            $product->code = $line['code'] ? mb_substr((string) $line['code'], 0, 60) : null;
            $product->description = mb_substr((string) $line['description'], 0, 255);
        }
        $newer = $product->last_purchased_on === null || $date === null || $date >= $product->last_purchased_on->toDateString();
        if ($newer) {
            $product->unit = $line['unit'] ?? $product->unit;
            $product->last_price_cents = (int) $line['unit_price_cents'];
            $product->last_vat_rate_bp = $line['vat_rate_bp'] ?? null;
            $product->last_purchased_on = $date ?? $product->last_purchased_on;
        }
        $product->times_purchased++;
        $product->save();

        return $isNew;
    }
}
