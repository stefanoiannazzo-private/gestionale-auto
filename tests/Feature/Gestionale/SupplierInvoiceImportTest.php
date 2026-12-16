<?php

namespace Tests\Feature\Gestionale;

use App\Enums\UserRole;
use App\Models\DocumentImport;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Imports\Parsers\Invoices\FibeRicambiInvoiceParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Importa documento › Fatture fornitori: layout scelto prima del caricamento, righe con targa
 * registrate come spese «Ricambi» solo dopo la conferma, lista prodotti per fornitore.
 * Fattura sintetica nel formato del testo PDF di FI.BE. Ricambi (targhe e importi inventati).
 */
class SupplierInvoiceImportTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $alfa;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->alfa = $this->makeTenant('alfa');
        $this->admin = $this->makeUser($this->alfa, UserRole::Admin, 'admin@alfa.test');
        $this->loginTenantUser($this->admin);
    }

    private function url(string $path = ''): string
    {
        return $this->tenantUrl($this->alfa, '/gestionale'.$path);
    }

    /** PDF sintetico con testo incorporato, una riga per elemento. */
    private function pdf(array $lines, string $name = 'acquisto.pdf'): UploadedFile
    {
        $ops = 'BT /F1 11 Tf 50 800 Td 14 TL';
        foreach ($lines as $l) {
            $ops .= ' ('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $l).') Tj T*';
        }
        $ops .= ' ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($ops)." >>\nstream\n{$ops}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $o) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$o}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $pdf .= sprintf("%010d 00000 n \n", $off);
        }
        $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

        return $this->realFile($name, $pdf);
    }

    private function realFile(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    /** Testo come lo estrae il PDF: descrizione, quantità, € listino [sconto], € importo+IVA+codice, € prezzo. */
    private function invoiceLines(string $number = '41', string $date = '30/11/2026', string $filterPrice = '12,00'): array
    {
        $filterAmount = number_format(2 * (float) str_replace(',', '.', $filterPrice), 2, ',', '');

        return [
            'Fattura',
            'C.F./P.Iva 12658920017',
            "n.{$number}",
            "del{$date}",
            'Destinatario',
            'Autosalone di prova',
            'C.F. XXXXXX00X00X000X P.Iva 00000000000',
            'FI.BE. RICAMBI S.A.S. DI MAIO STEFANO & C.',
            '0099Codice Cliente',
            'AA111AA PANDA',
            "FILTRO OLIO 2pz € {$filterPrice} € {$filterAmount}22FO100 € {$filterPrice}",
            'LIQUIDO PER CIRCUITI DI',
            'RAFFREDDAMENTO',
            '1pz € 20,0050% € 10,0022LQ200 € 10,00',
            '1 € 0,00 € 0,0022€ 0,00',
            'BB222BB YARIS 1 € 0,00 € 0,0022€ 0,00',
            'SPAZZOLA TERGI 1pz € 5,00 € 5,0022€ 5,00',
            'LUBRIFICANTE 5W30 4L € 9,00 € 36,00225W30 € 9,00',
            'Tot. imponibile',
            'Tot. Iva',
            '€ '.number_format(((float) str_replace(',', '.', $filterAmount)) + 51, 2, ',', '.'),
            '€ 0,00',
            'Tot. documento € 0,00',
        ];
    }

    private function uploadInvoice(array $lines, string $layout = 'fibe_ricambi'): DocumentImport
    {
        $this->post($this->url('/importazioni'), ['sezione' => 'fatture', 'layout' => $layout, 'files' => [$this->pdf($lines, 'fattura.pdf')]])
            ->assertSessionHasNoErrors()->assertRedirect();

        return DocumentImport::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    private function vehicle(string $plate, string $vin): int
    {
        $this->post($this->url('/veicoli'), ['type' => 'car', 'make' => 'Fiat', 'model' => 'Panda', 'vin' => $vin, 'plate' => $plate, 'mileage_km' => 30000, 'color' => 'Bianco'])
            ->assertSessionHasNoErrors();

        return (int) DB::table('stock_entries')->max('id');
    }

    public function test_parser_reads_lines_plates_codes_and_multiline_descriptions(): void
    {
        $text = implode("\n", $this->invoiceLines());
        $p = new FibeRicambiInvoiceParser;
        $this->assertTrue($p->supports($text));
        $r = $p->parse($text);

        $this->assertSame('12658920017', $r->supplier['vat_number']);
        $this->assertSame('41', $r->number);
        $this->assertSame('2026-11-30', $r->date);
        $this->assertCount(4, $r->lines);
        $this->assertSame(['AA111AA', 'AA111AA', 'BB222BB', 'BB222BB'], array_column($r->lines, 'plate'));
        $this->assertSame(['FO100', 'LQ200', null, '5W30'], array_column($r->lines, 'code'));
        $this->assertSame('LIQUIDO PER CIRCUITI DI RAFFREDDAMENTO', $r->lines[1]['description']);
        $this->assertSame('50%', $r->lines[1]['discount']);
        $this->assertSame([2400, 1000, 500, 3600], array_column($r->lines, 'amount_cents'));
        $this->assertSame(2200, $r->lines[0]['vat_rate_bp']);
        $this->assertSame('l', $r->lines[3]['unit']);
        $this->assertSame(7500, $r->netCents);
        $this->assertNotContains(true, array_map(fn ($w) => str_contains($w, 'somma delle righe'), $r->warnings));
    }

    public function test_a_missing_line_is_reported_against_the_invoice_total(): void
    {
        $lines = array_values(array_filter($this->invoiceLines(), fn ($l) => ! str_starts_with($l, 'SPAZZOLA')));
        $r = (new FibeRicambiInvoiceParser)->parse(implode("\n", $lines));

        $this->assertCount(3, $r->lines);
        $this->assertTrue(collect($r->warnings)->contains(fn ($w) => str_contains($w, 'non corrisponde al totale imponibile')));
    }

    public function test_upload_reads_the_invoice_and_registers_nothing_before_confirmation(): void
    {
        $entry = $this->vehicle('AA111AA', 'ZFA31200000111111');
        $import = $this->uploadInvoice($this->invoiceLines());

        $this->assertSame('needs_review', $import->status->value);
        $this->assertSame('supplier_invoice', $import->kind);
        $this->assertSame('fibe_ricambi', $import->layout);
        $this->assertSame(0, DB::table('cost_entries')->count());
        $this->assertSame(0, DB::table('suppliers')->count());

        $this->get($this->url("/importazioni/{$import->id}"))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Gestionale/Imports/Invoice')
            ->where('invoice.number', '41')
            ->has('invoice.lines', 4)
            ->where('plates.0.plate', 'AA111AA')
            ->where('plates.0.entry.id', $entry)
            ->where('plates.1.plate', 'BB222BB')
            ->where('plates.1.entry', null)
            ->where('supplierMatch', null));

        $this->get($this->url('/importazioni?sezione=fatture'))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('section', 'fatture')->has('imports.data', 1)->where('layouts.0.value', 'fibe_ricambi'));
        $this->get($this->url('/importazioni'))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('section', 'contratti')->has('imports.data', 0)->where('layouts.0.value', 'auto1'));
    }

    public function test_confirming_registers_parts_costs_on_the_vehicles_and_fills_the_product_list(): void
    {
        $entry = $this->vehicle('AA111AA', 'ZFA31200000111111');
        $other = $this->vehicle('CC333CC', 'ZFA31200000333333');
        $import = $this->uploadInvoice($this->invoiceLines());

        // Righe 0 e 1 (targa AA111AA) sul suo veicolo; riga 2 (targa sconosciuta) assegnata a mano; riga 3 esclusa.
        $this->post($this->url("/importazioni/{$import->id}/conferma-fattura"), [
            'create_supplier' => true, 'assign' => [0 => $entry, 1 => $entry, 2 => $other], 'save_products' => true,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $supplier = DB::table('suppliers')->sole();
        $this->assertSame('12658920017', $supplier->vat_number);
        $costs = DB::table('cost_entries')->orderBy('id')->get();
        $this->assertCount(3, $costs);
        $this->assertSame(['parts', 'parts', 'parts'], $costs->pluck('category')->all());
        $this->assertSame([$entry, $entry, $other], $costs->pluck('stock_entry_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(2400, (int) $costs[0]->net_cents);
        $this->assertSame(528, (int) $costs[0]->vat_cents);
        $this->assertSame('plus_vat', $costs[0]->vat_mode);
        $this->assertSame('2026-11-30', $costs[0]->incurred_on);
        $this->assertSame((int) $supplier->id, (int) $costs[0]->supplier_id);
        $this->assertSame($import->id, (int) $costs[0]->document_import_id);
        $this->assertStringContainsString('FO100 · FILTRO OLIO · 2 pz · fatt. 41 del 30/11/2026', $costs[0]->description);

        $this->assertSame(4, DB::table('supplier_products')->count());
        $this->assertSame('confirmed', $import->fresh()->status->value);

        // Conferma ripetuta: rifiutata, nessuna spesa doppia.
        $this->post($this->url("/importazioni/{$import->id}/conferma-fattura"), ['create_supplier' => true, 'assign' => [0 => $entry]])->assertSessionHas('error');
        $this->assertSame(3, DB::table('cost_entries')->count());

        $this->get($this->url("/importazioni/{$import->id}"))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('result.costs', 3)->where('result.vehicles', 2)->has('result.costs_list', 3));
        $this->get($this->url("/veicoli/{$entry}"))->assertOk();
    }

    public function test_a_second_invoice_updates_products_and_flags_a_repeated_invoice(): void
    {
        $entry = $this->vehicle('AA111AA', 'ZFA31200000111111');
        $first = $this->uploadInvoice($this->invoiceLines());
        $this->post($this->url("/importazioni/{$first->id}/conferma-fattura"), ['create_supplier' => true, 'assign' => [0 => $entry], 'save_products' => true])->assertRedirect();
        $supplierId = (int) DB::table('suppliers')->value('id');

        $second = $this->uploadInvoice($this->invoiceLines('57', '31/12/2026', '13,50'));
        $this->get($this->url("/importazioni/{$second->id}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('supplierMatch.id', $supplierId)->where('duplicate', null));
        $this->post($this->url("/importazioni/{$second->id}/conferma-fattura"), ['supplier_id' => $supplierId, 'assign' => [], 'save_products' => true])->assertRedirect();

        $this->assertSame(1, DB::table('suppliers')->count());
        $this->assertSame(4, DB::table('supplier_products')->count());
        $filter = DB::table('supplier_products')->where('code', 'FO100')->sole();
        $this->assertSame(1350, (int) $filter->last_price_cents);
        $this->assertSame(2, (int) $filter->times_purchased);
        $this->assertSame('2026-12-31', $filter->last_purchased_on);

        // La stessa fattura caricata di nuovo viene segnalata come già confermata.
        $again = $this->uploadInvoice($this->invoiceLines());
        $this->get($this->url("/importazioni/{$again->id}"))->assertInertia(fn (AssertableInertia $p) => $p->where('duplicate.id', $first->id));
    }

    public function test_layout_is_required_for_invoices_and_a_wrong_layout_is_reported(): void
    {
        $this->post($this->url('/importazioni'), ['sezione' => 'fatture', 'files' => [$this->pdf($this->invoiceLines())]])->assertSessionHasErrors('layout');
        $this->post($this->url('/importazioni'), ['sezione' => 'fatture', 'layout' => 'auto1', 'files' => [$this->pdf($this->invoiceLines())]])->assertSessionHasErrors('layout');

        $import = $this->uploadInvoice(['FATTURA DI UN ALTRO FORNITORE', 'n. 1 del 01/12/2026', 'Tot. documento € 10,00']);
        $this->assertTrue(collect($import->warnings)->contains(fn ($w) => str_contains($w, 'non sembra una fattura')));
        $this->assertSame([], $import->details['lines']);
    }

    public function test_contract_layout_chosen_before_upload_forces_its_parser(): void
    {
        $this->post($this->url('/importazioni'), ['sezione' => 'contratti', 'layout' => 'auto1', 'files' => [$this->pdf(['DOCUMENTO GENERICO', 'Targa: ZZ 123 ZZ'])]])
            ->assertSessionHasNoErrors();
        $import = DocumentImport::withoutGlobalScopes()->latest('id')->firstOrFail();

        $this->assertSame('vehicle_contract', $import->kind);
        $this->assertSame('auto1', $import->parser);
        $this->assertTrue(collect($import->warnings)->contains(fn ($w) => str_contains($w, 'non sembra un «Contratto AUTO1»')));
    }

    public function test_operator_without_economics_cannot_import_invoices(): void
    {
        $import = $this->uploadInvoice($this->invoiceLines());
        $operator = $this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test');
        $this->loginTenantUser($operator);

        $this->get($this->url('/importazioni'))->assertInertia(fn (AssertableInertia $p) => $p->where('canInvoices', false)->has('sections', 1));
        $this->get($this->url('/importazioni?sezione=fatture'))->assertInertia(fn (AssertableInertia $p) => $p->has('imports.data', 0));
        $this->post($this->url('/importazioni'), ['sezione' => 'fatture', 'layout' => 'fibe_ricambi', 'files' => [$this->pdf($this->invoiceLines())]])->assertForbidden();
        $this->get($this->url("/importazioni/{$import->id}"))->assertForbidden();
        $this->get($this->url("/importazioni/{$import->id}/file"))->assertForbidden();
        $this->post($this->url("/importazioni/{$import->id}/conferma-fattura"), ['create_supplier' => true])->assertForbidden();
    }

    public function test_products_can_be_managed_by_hand_without_duplicates(): void
    {
        $this->post($this->url('/fornitori'), ['company_name' => 'Ricambi di prova', 'country' => 'IT'])->assertSessionHasNoErrors();
        $supplierId = (int) DB::table('suppliers')->value('id');

        $this->post($this->url("/fornitori/{$supplierId}/prodotti"), ['code' => 'ab-12', 'description' => 'Pastiglie freno', 'unit' => 'pz', 'price' => '25,40', 'vat_rate' => 22])->assertSessionHasNoErrors();
        $this->post($this->url("/fornitori/{$supplierId}/prodotti"), ['code' => 'AB 12', 'description' => 'Altro nome'])->assertSessionHasErrors('code');
        $product = DB::table('supplier_products')->sole();
        $this->assertSame(2540, (int) $product->last_price_cents);
        $this->assertSame('manual', $product->source);

        $this->put($this->url("/fornitori/{$supplierId}/prodotti/{$product->id}"), ['code' => 'AB12', 'description' => 'Pastiglie freno anteriori', 'price' => '26,00'])->assertSessionHasNoErrors();
        $this->get($this->url("/fornitori/{$supplierId}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('products.0.description', 'Pastiglie freno anteriori')->where('products.0.price', '26,00'));

        // L'operatore vede la lista senza prezzi e non li cambia.
        $operator = $this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test');
        $this->loginTenantUser($operator);
        $this->get($this->url("/fornitori/{$supplierId}"))->assertInertia(fn (AssertableInertia $p) => $p->where('products.0.price', null));
        $this->put($this->url("/fornitori/{$supplierId}/prodotti/{$product->id}"), ['description' => 'Pastiglie', 'price' => '1,00'])->assertSessionHasNoErrors();
        $this->assertSame(2600, (int) DB::table('supplier_products')->value('last_price_cents'));

        $this->delete($this->url("/fornitori/{$supplierId}/prodotti/{$product->id}"))->assertRedirect();
        $this->assertSame(0, DB::table('supplier_products')->count());
    }

    public function test_products_are_isolated_between_tenants(): void
    {
        $this->post($this->url('/fornitori'), ['company_name' => 'Ricambi di prova', 'country' => 'IT'])->assertSessionHasNoErrors();
        $supplierId = (int) DB::table('suppliers')->value('id');
        $this->post($this->url("/fornitori/{$supplierId}/prodotti"), ['description' => 'Pastiglie freno'])->assertSessionHasNoErrors();
        $productId = (int) DB::table('supplier_products')->value('id');

        $beta = $this->makeTenant('beta');
        $this->loginTenantUser($this->makeUser($beta, UserRole::Admin, 'admin@beta.test'));
        $this->post($this->tenantUrl($beta, "/gestionale/fornitori/{$supplierId}/prodotti"), ['description' => 'Intruso'])->assertNotFound();
        $this->delete($this->tenantUrl($beta, "/gestionale/fornitori/{$supplierId}/prodotti/{$productId}"))->assertNotFound();
        $this->assertSame(1, DB::table('supplier_products')->count());
    }
}
