<?php

namespace App\Http\Controllers\Gestionale;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Services\Suppliers\SupplierProductService;
use App\Support\Money;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Lista prodotti di un fornitore, inserimento e correzione a mano (permesso suppliers.manage). */
class SupplierProductController extends Controller
{
    public function __construct(private readonly SupplierProductService $products) {}

    public function store(Request $request, Supplier $supplier): RedirectResponse
    {
        $this->products->save($supplier, null, $this->validated($request, null), $request->user());

        return back()->with('status', 'Prodotto aggiunto alla lista.');
    }

    public function update(Request $request, Supplier $supplier, SupplierProduct $product): RedirectResponse
    {
        $this->products->save($supplier, $product, $this->validated($request, $product), $request->user());

        return back()->with('status', 'Prodotto aggiornato.');
    }

    public function destroy(Supplier $supplier, SupplierProduct $product): RedirectResponse
    {
        $this->products->delete($supplier, $product);

        return back()->with('status', 'Prodotto tolto dalla lista.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?SupplierProduct $product): array
    {
        $economics = $request->user()->hasPermission(Permission::EconomicsView);
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:60'],
            'description' => ['required', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:10'],
            'price' => ['nullable', 'string', 'max:20', function (string $a, mixed $v, Closure $fail) {
                if ($v !== null && $v !== '' && ! Money::isValid((string) $v)) {
                    $fail('Importo non valido: usa per esempio 12,50.');
                }
            }],
            'vat_rate' => ['nullable', 'integer', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['code' => 'codice', 'description' => 'descrizione', 'price' => 'prezzo']);

        $out = [
            'code' => ($data['code'] ?? '') !== '' ? trim($data['code']) : null,
            'description' => trim($data['description']),
            'unit' => ($data['unit'] ?? '') !== '' ? trim($data['unit']) : null,
            'notes' => $data['notes'] ?? null,
        ];
        // Chi non vede i dati economici non cambia i prezzi: restano quelli salvati.
        if ($economics) {
            $out['last_price_cents'] = ($data['price'] ?? '') !== '' ? Money::parse($data['price']) : null;
            $out['last_vat_rate_bp'] = isset($data['vat_rate']) ? $data['vat_rate'] * 100 : null;
        }

        return $out;
    }
}
