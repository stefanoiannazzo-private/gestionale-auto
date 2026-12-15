<?php

namespace Tests\Feature\Gestionale;

use App\Enums\UserRole;
use App\Models\DocumentImport;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Imports\ImportException;
use App\Services\Imports\Ocr\OcrEngine;
use App\Services\Imports\Parsers\Auto1ContractParser;
use App\Services\Imports\Parsers\GenericIdentifiersParser;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Accettazione Fase 7: nessuna scheda sovrascritta o creata senza conferma; un documento senza
 * chilometri non produce un valore inventato; l'assenza del campione reale non è mascherata.
 * I documenti di prova sono sintetici (nessun dato personale reale).
 */
class DocumentImportTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $alfa;

    private User $admin;

    private const VIN = 'ZFA31200000123456';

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

    private function png(): UploadedFile
    {
        $img = imagecreatetruecolor(200, 100);
        ob_start();
        imagepng($img);

        return $this->realFile('scansione.png', (string) ob_get_clean());
    }

    private function sampleLines(array $extra = []): array
    {
        return ['DOCUMENTO DI PROVA SINTETICO', 'Telaio: '.self::VIN, 'Targa: ZZ 123 ZZ', 'Data prima immatricolazione: 15/04/2019', 'Percorrenza: 48.000 km', ...$extra];
    }

    private function upload(UploadedFile $file): DocumentImport
    {
        $this->post($this->url('/importazioni'), ['files' => [$file]])->assertSessionHasNoErrors()->assertRedirect();

        return DocumentImport::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    private function confirm(DocumentImport $import, array $data): TestResponse
    {
        return $this->post($this->url("/importazioni/{$import->id}/conferma"), $data);
    }

    private function existingVehicle(array $over = []): int
    {
        $this->post($this->url('/veicoli'), array_replace(['type' => 'car', 'make' => 'Fiat', 'model' => 'Panda', 'vin' => self::VIN, 'plate' => 'ZZ123ZZ', 'mileage_km' => 30000, 'color' => 'Bianco'], $over))
            ->assertSessionHasNoErrors();

        return (int) DB::table('stock_entries')->max('id');
    }

    public function test_upload_reads_only_values_present_and_creates_nothing_before_confirmation(): void
    {
        $import = $this->upload($this->pdf($this->sampleLines()));

        $this->assertSame('needs_review', $import->status->value);
        $this->assertSame('pdf_text', $import->text_source);
        $this->assertSame('generico', $import->parser);
        $this->assertSame(['vin', 'plate', 'mileage_km', 'registration_year', 'registration_month'], array_keys($import->fields));
        $this->assertSame(self::VIN, $import->fields['vin']['value']);
        $this->assertSame('ZZ123ZZ', $import->fields['plate']['value']);
        $this->assertSame(48000, $import->fields['mileage_km']['value']);
        $this->assertSame(2019, $import->fields['registration_year']['value']);
        $this->assertStringStartsWith("tenants/{$this->alfa->id}/imports/", $import->path);
        $this->assertSame(0, DB::table('stock_entries')->count());

        $this->get($this->url("/importazioni/{$import->id}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Gestionale/Imports/Show')
            ->where('fields', fn ($f) => collect($f)->firstWhere('key', 'make')['value'] === '' && ! collect($f)->firstWhere('key', 'make')['from_document']
                && collect($f)->firstWhere('key', 'vin')['from_document'])
            ->where('matches', []));
    }

    public function test_a_document_without_kilometres_produces_no_value(): void
    {
        $import = $this->upload($this->pdf(['DOCUMENTO DI PROVA SINTETICO', 'Telaio: '.self::VIN, 'Prezzo concordato 48000 euro', 'Anno 2019']));

        $this->assertArrayNotHasKey('mileage_km', $import->fields);
        $this->assertArrayNotHasKey('registration_year', $import->fields);

        $this->confirm($import, ['mode' => 'new', 'type' => 'car', 'make' => 'Fiat', 'vin' => self::VIN])->assertRedirect();
        $this->assertNull(DB::table('stock_entries')->value('mileage_km'));
    }

    public function test_ambiguous_values_are_reported_not_chosen(): void
    {
        $parsed = (new GenericIdentifiersParser)->parse("Telaio ZFA31200000123456\nAltro telaio WVWZZZ1KZAW000001\n12.000 km e poi 15.000 km");
        $this->assertArrayNotHasKey('vin', $parsed->fields);
        $this->assertArrayNotHasKey('mileage_km', $parsed->fields);
        $this->assertCount(2, $parsed->warnings);

        // Parole di 17 lettere o numeri lunghi non sono telai.
        $this->assertSame([], (new GenericIdentifiersParser)->parse('ABCDEFGHJKLMNPRST 12345678901234567')->fields);
    }

    public function test_confirming_creates_a_draft_vehicle_with_the_purchase_document(): void
    {
        $import = $this->upload($this->pdf($this->sampleLines()));

        $this->confirm($import, ['mode' => 'new', 'vin' => self::VIN])->assertSessionHasErrors(['type', 'make']);
        $this->confirm($import, ['mode' => 'new', 'type' => 'car', 'make' => 'Fiat', 'model' => 'Panda', 'vin' => self::VIN, 'plate' => 'ZZ123ZZ', 'mileage_km' => '48000', 'purchase_price' => '6.500'])
            ->assertRedirect();

        $entry = DB::table('stock_entries')->sole();
        $this->assertSame('draft', $entry->editorial_status);
        $this->assertSame(48000, (int) $entry->mileage_km);
        $this->assertSame(650000, (int) $entry->purchase_price_cents);
        $doc = DB::table('documents')->sole();
        $this->assertSame('purchase', $doc->category);
        $this->assertSame($entry->id, $doc->stock_entry_id);
        $this->assertNotSame($import->path, $doc->path);
        Storage::disk('private')->assertExists([$doc->path, $import->path]);

        $fresh = $import->fresh();
        $this->assertSame('confirmed', $fresh->status->value);
        $this->assertSame($entry->id, $fresh->stock_entry_id);
        $this->assertSame($doc->id, $fresh->document_id);

        // Una seconda conferma non crea un altro veicolo.
        $this->confirm($import, ['mode' => 'new', 'type' => 'car', 'make' => 'Fiat'])->assertSessionHas('error');
        $this->assertSame(1, DB::table('stock_entries')->count());
    }

    public function test_existing_vehicle_is_updated_only_in_the_chosen_fields(): void
    {
        $entryId = $this->existingVehicle();
        $import = $this->upload($this->pdf($this->sampleLines()));

        $this->get($this->url("/importazioni/{$import->id}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('matches.0.by', 'telaio')->where('matches.0.open_entry_id', $entryId)->where('matches.0.current.mileage_km', '30000'));

        // Con lo stesso telaio non si crea un secondo veicolo.
        $this->confirm($import, ['mode' => 'new', 'type' => 'car', 'make' => 'Fiat', 'vin' => self::VIN])->assertSessionHas('error');
        $this->assertSame(1, DB::table('vehicles')->count());

        $this->confirm($import, ['mode' => 'update', 'target_id' => $entryId, 'apply' => ['mileage_km', 'registration_year'], 'mileage_km' => '48000', 'registration_year' => '2019', 'plate' => 'AB999CD', 'make' => 'Lancia'])
            ->assertRedirect();

        $vehicle = DB::table('vehicles')->sole();
        $this->assertSame(48000, (int) DB::table('stock_entries')->where('id', $entryId)->value('mileage_km'));
        $this->assertSame(2019, (int) $vehicle->registration_year);
        $this->assertSame('ZZ123ZZ', $vehicle->plate); // non spuntata: invariata
        $this->assertSame('Bianco', $vehicle->color);
        $this->assertSame('Fiat', DB::table('vehicle_makes')->where('id', $vehicle->make_id)->value('name'));
        $this->assertSame(1, DB::table('documents')->where('stock_entry_id', $entryId)->count());
    }

    public function test_a_sold_vehicle_gets_a_new_stock_entry(): void
    {
        $entryId = $this->existingVehicle();
        DB::table('stock_entries')->where('id', $entryId)->update(['commercial_status' => 'sold']);
        $vehicleId = (int) DB::table('vehicles')->value('id');
        $import = $this->upload($this->pdf($this->sampleLines()));

        $this->confirm($import, ['mode' => 'update', 'target_id' => $entryId, 'apply' => ['mileage_km'], 'mileage_km' => '48000'])->assertSessionHas('error');
        $this->confirm($import, ['mode' => 'new_cycle', 'target_id' => $vehicleId, 'apply' => ['mileage_km'], 'mileage_km' => '48000'])->assertRedirect();

        $this->assertSame(2, DB::table('stock_entries')->where('vehicle_id', $vehicleId)->count());
        $this->assertSame(48000, (int) DB::table('stock_entries')->where('vehicle_id', $vehicleId)->where('commercial_status', 'for_sale')->value('mileage_km'));
    }

    public function test_same_plate_requires_explicit_confirmation_of_a_different_vehicle(): void
    {
        $this->existingVehicle(['vin' => null]);
        $import = $this->upload($this->pdf(['DOCUMENTO DI PROVA SINTETICO', 'Targa ZZ 123 ZZ']));

        $this->get($this->url("/importazioni/{$import->id}"))->assertInertia(fn (AssertableInertia $p) => $p->where('matches.0.by', 'targa'));
        $this->confirm($import, ['mode' => 'new', 'type' => 'car', 'make' => 'Fiat', 'plate' => 'ZZ123ZZ'])->assertSessionHas('error');
        $this->confirm($import, ['mode' => 'new', 'type' => 'car', 'make' => 'Fiat', 'plate' => 'ZZ123ZZ', 'ignore_plate_match' => true])->assertRedirect();
        $this->assertSame(2, DB::table('vehicles')->count());
    }

    public function test_scans_without_ocr_fail_clearly_and_can_be_filled_by_hand(): void
    {
        $import = $this->upload($this->png());
        $this->assertSame('failed', $import->status->value);
        $this->assertStringContainsString('inserisci i dati a mano', $import->error);
        $this->assertSame([], $import->fields);

        $this->post($this->url("/importazioni/{$import->id}/riprova"))->assertSessionHas('status');
        $this->assertSame(2, $import->fresh()->attempts);

        $this->confirm($import, ['mode' => 'new', 'type' => 'motorcycle', 'make' => 'Ducati'])->assertRedirect();
        $this->assertSame('confirmed', $import->fresh()->status->value);
    }

    public function test_a_configured_ocr_engine_reads_scans_with_a_warning(): void
    {
        $this->app->bind(OcrEngine::class, fn () => new class implements OcrEngine
        {
            public function name(): string
            {
                return 'fake';
            }

            public function available(): bool
            {
                return true;
            }

            public function recognize(string $imagePath): string
            {
                return 'Scansione di prova - telaio ZFA31200000123456';
            }
        });

        $import = $this->upload($this->png());
        $this->assertSame('needs_review', $import->status->value);
        $this->assertSame('ocr', $import->text_source);
        $this->assertSame(self::VIN, $import->fields['vin']['value']);
        $this->assertStringContainsString('scansione', $import->warnings[0]);
    }

    public function test_unavailable_ocr_provider_leaves_the_import_recoverable(): void
    {
        $this->app->bind(OcrEngine::class, fn () => new class implements OcrEngine
        {
            public function name(): string
            {
                return 'fake';
            }

            public function available(): bool
            {
                return true;
            }

            public function recognize(string $imagePath): string
            {
                throw new ImportException('Il servizio di lettura delle scansioni non ha risposto.');
            }
        });

        $import = $this->upload($this->png());
        $this->assertSame('failed', $import->status->value);
        $this->assertSame('Il servizio di lettura delle scansioni non ha risposto.', $import->error);
    }

    public function test_corrupt_pdf_and_duplicate_files_are_reported(): void
    {
        $broken = $this->upload($this->realFile('rotto.pdf', "%PDF-1.4\nnon è un pdf valido"));
        $this->assertSame('failed', $broken->status->value);

        $content = $this->pdf($this->sampleLines());
        $first = $this->upload($content);
        $second = $this->upload($this->realFile('copia.pdf', file_get_contents($content->getRealPath())));
        $this->assertSame([], array_values(array_filter($first->warnings, fn ($w) => str_contains($w, 'già stato caricato'))));
        $this->assertStringContainsString("importazione n. {$first->id}", $second->warnings[0]);
    }

    public function test_discarding_deletes_the_file(): void
    {
        $import = $this->upload($this->pdf($this->sampleLines()));
        $this->post($this->url("/importazioni/{$import->id}/scarta"))->assertRedirect();

        $fresh = $import->fresh();
        $this->assertSame('discarded', $fresh->status->value);
        $this->assertNull($fresh->extracted_text);
        Storage::disk('private')->assertMissing($import->path);
        $this->confirm($import, ['mode' => 'new', 'type' => 'car', 'make' => 'Fiat'])->assertSessionHas('error');
    }

    public function test_operator_without_economics_cannot_set_purchase_data(): void
    {
        $operator = $this->makeUser($this->alfa, UserRole::Operator, 'op@alfa.test');
        $this->loginTenantUser($operator);
        $import = $this->upload($this->pdf($this->sampleLines()));

        $this->get($this->url("/importazioni/{$import->id}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('canEconomics', false)
            ->where('fields', fn ($f) => ! collect($f)->pluck('key')->contains('purchase_price')));
        $this->confirm($import, ['mode' => 'new', 'type' => 'car', 'make' => 'Fiat', 'purchase_price' => '9.999', 'purchase_date' => now()->toDateString()])->assertRedirect();

        $entry = DB::table('stock_entries')->sole();
        $this->assertNull($entry->purchase_price_cents);
        $this->assertNull($entry->purchase_date);
    }

    public function test_imports_are_isolated_between_tenants_and_private(): void
    {
        $import = $this->upload($this->pdf($this->sampleLines()));
        $this->get($this->url("/importazioni/{$import->id}/file"))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $beta = $this->makeTenant('beta');
        $this->loginTenantUser($this->makeUser($beta, UserRole::Admin, 'admin@beta.test'));
        $this->get($this->tenantUrl($beta, "/gestionale/importazioni/{$import->id}"))->assertNotFound();
        $this->get($this->tenantUrl($beta, "/gestionale/importazioni/{$import->id}/file"))->assertNotFound();
        $this->post($this->tenantUrl($beta, "/gestionale/importazioni/{$import->id}/conferma"), ['mode' => 'new', 'type' => 'car', 'make' => 'Fiat'])->assertNotFound();

        $this->post($this->tenantUrl($beta, '/gestionale/importazioni'), ['files' => [UploadedFile::fake()->createWithContent('x.html', '<html></html>')]])->assertSessionHasErrors('files.0');
        $this->assertSame(1, app(TenantContext::class)->run($this->alfa, fn () => DocumentImport::query()->count()));
    }

    public function test_index_lists_imports(): void
    {
        $this->upload($this->pdf($this->sampleLines()));
        $this->get($this->url('/importazioni'))->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Gestionale/Imports/Index')->has('imports.data', 1)->where('imports.data.0.found', 5)->where('ocrActive', false));
    }

    /** Contratto AUTO1 sintetico: stessa struttura del documento reale, dati inventati. */
    private function auto1Lines(): array
    {
        return [
            'AUTO1 Car Trade S.r.l.', 'Via di Prova 1, 20100 Milano',
            'Contratto di Vendita Auto Usate - senza garanzie - e Fattura Proforma / Conferma d ordine',
            'A / To Data / Date 26.10.2026', 'RIVENDITORE DI PROVA', 'Numero d Ordine Order No.ITTPR00000001',
            '001 Veicolo Car FE00001 M 1.133,00',
            'Marca / Modello:', 'Brand / Model', 'Fiat / Panda 1.2 Easy',
            'Telaio / Targa:', 'Vin / License Plate', self::VIN.' / ZZ123ZZ',
            'Lettura contachilometri:', 'Odometer Reading', '122.781 km',
            'Anno di prima immatricolazione (gg.mm.aaaa):', 'First Registration (dd.mm.yyyy)', '03.07.2007',
            '002 * Servizi di gestione documentale Document Handling Fee FE00001 I 339,00',
            '003 * Servizi di gestione auto Car Handling Fee FE00001 I 239,00',
            '004 * Commissione per l asta Auction Fee FE00001 I 517,00',
            'Totale € Total €', '2.228,00',
        ];
    }

    public function test_auto1_contract_fills_every_vehicle_field_and_the_contract_summary(): void
    {
        $import = $this->upload($this->pdf($this->auto1Lines(), 'contratto.pdf'));

        $this->assertSame('auto1', $import->parser);
        $this->assertSame([], $import->warnings);
        // MySQL riordina le chiavi delle colonne JSON: si confrontano ordinate.
        $expected = [
            'make' => 'Fiat', 'model' => 'Panda', 'version' => '1.2 Easy', 'vin' => self::VIN, 'plate' => 'ZZ123ZZ', 'mileage_km' => 122781,
            'registration_year' => 2007, 'registration_month' => 7, 'purchase_date' => '2026-10-26', 'purchase_price_cents' => 113300, 'type' => 'car',
        ];
        $found = array_map(fn ($f) => $f['value'], $import->fields);
        ksort($expected);
        ksort($found);
        $this->assertSame($expected, $found);
        $this->assertSame('ITTPR00000001', $import->details['order_number']);
        $this->assertSame(109500, $import->details['fees_cents']);
        $this->assertSame(222800, $import->details['total_cents']);

        $this->get($this->url("/importazioni/{$import->id}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('import.details.supplier', 'AUTO1 Car Trade S.r.l.')
            ->where('import.details.vehicle', '1.133,00')
            ->where('import.details.fees.2.description', "Commissione per l'asta")
            ->where('import.details.fees_addable', true)
            ->where('import.can_read_in_browser', false));
    }

    public function test_auto1_contract_from_a_scan_tolerates_ocr_layout(): void
    {
        // Ordine e difetti tipici della lettura di una scansione: valori sulla riga dell'etichetta inglese, «AUTOI», importi a parte.
        $text = implode("\n", ['AUTOI Car Trade S.r.l.', 'Contratto di Vendita Auto Usate - senza garanzie', 'A/To Data / Date 26.10.2026',
            '001. Veicolo car FE00001 M 133,00', 'Marca / Modello: x $', 'Brand / Model Fiat / Panda 1.2 Easy', 'Vin/ License Plate ZFA31200000I23456 / ZZ123ZZ',
            'rai 122.781 km', 'First Registration (dd.mm.yyyy) 03.07.2007', '002 * Servizi di gestione documentale pocument Handling Fee FE00001',
            '002 * Servizi di gestione documentale Document Handling Fee FE00001 | 339,00', 'Totale € Total € 472,00']);
        $parser = new Auto1ContractParser;
        $this->assertTrue($parser->supports($text));
        $r = $parser->parse($text);

        $this->assertSame(['Fiat', 'Panda', '1.2 Easy', self::VIN, 'ZZ123ZZ', 122781, 2007, 13300],
            [$r->fields['make'], $r->fields['model'], $r->fields['version'], $r->fields['vin'], $r->fields['plate'], $r->fields['mileage_km'], $r->fields['registration_year'], $r->fields['purchase_price_cents']]);
        $this->assertSame([['description' => 'Servizi di gestione documentale', 'vat_key' => null, 'amount_cents' => 33900]], $r->details['fees']);
        $this->assertSame([], $r->warnings);
        $this->assertFalse($parser->supports(implode("\n", $this->sampleLines())));
    }

    public function test_auto1_fees_become_vehicle_costs_with_the_auto1_supplier_only_when_asked(): void
    {
        $import = $this->upload($this->pdf($this->auto1Lines(), 'contratto.pdf'));
        $base = ['mode' => 'new', 'type' => 'car', 'make' => 'Fiat', 'model' => 'Panda', 'vin' => self::VIN, 'plate' => 'ZZ123ZZ', 'purchase_date' => '2026-10-26', 'purchase_price' => '1.133,00'];
        $this->confirm($import, [...$base, 'add_fees' => true])->assertSessionHasNoErrors()->assertRedirect();

        $costs = DB::table('cost_entries')->orderBy('id')->get();
        $this->assertSame([33900, 23900, 51700], $costs->pluck('total_cents')->map(fn ($c) => (int) $c)->all());
        $this->assertSame('AUTO1 – Commissione per l\'asta (ordine ITTPR00000001)', $costs[2]->description);
        $this->assertSame(['no_vat'], $costs->pluck('vat_mode')->unique()->values()->all());
        $this->assertSame('2026-10-26', (string) $costs[0]->incurred_on);
        $supplier = DB::table('suppliers')->sole();
        $this->assertSame('AUTO1 Car Trade S.r.l.', $supplier->company_name);
        $this->assertSame('IT04927460230', $supplier->vat_number);
        $this->assertSame([$supplier->id], $costs->pluck('supplier_id')->unique()->values()->all());

        // Secondo contratto: stesso fornitore, nessuna commissione se non richiesta.
        $other = $this->upload($this->pdf(str_replace([self::VIN, 'ZZ123ZZ'], ['WVWZZZ1KZAW000001', 'ZZ124ZZ'], $this->auto1Lines()), 'contratto2.pdf'));
        $this->confirm($other, [...$base, 'vin' => 'WVWZZZ1KZAW000001', 'plate' => 'ZZ124ZZ'])->assertRedirect();
        $this->assertSame(3, DB::table('cost_entries')->count());
        $this->assertSame(1, DB::table('suppliers')->count());
    }

    public function test_operator_sees_the_contract_summary_without_amounts_and_adds_no_fees(): void
    {
        $import = $this->upload($this->pdf($this->auto1Lines(), 'contratto.pdf'));
        $this->loginTenantUser($this->makeUser($this->alfa, UserRole::Operator, 'op2@alfa.test'));

        $this->get($this->url("/importazioni/{$import->id}"))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('import.details.order_number', 'ITTPR00000001')
            ->where('import.details.vehicle', null)->where('import.details.fees', [])->where('import.details.fees_addable', false));
        $this->confirm($import, ['mode' => 'new', 'type' => 'car', 'make' => 'Fiat', 'vin' => self::VIN, 'plate' => 'ZZ123ZZ', 'add_fees' => true])->assertRedirect();
        $this->assertSame(0, DB::table('cost_entries')->count());
    }

    public function test_a_scan_can_be_read_in_the_browser_and_only_the_text_reaches_the_server(): void
    {
        $import = $this->upload($this->png());
        $this->assertSame('failed', $import->status->value);
        $this->assertStringContainsString('Leggi la scansione', $import->error);
        $this->get($this->url("/importazioni/{$import->id}"))->assertInertia(fn (AssertableInertia $p) => $p->where('import.can_read_in_browser', true));

        $this->post($this->url("/importazioni/{$import->id}/testo-scansione"), ['text' => 'poco'])->assertSessionHas('error');
        $this->post($this->url("/importazioni/{$import->id}/testo-scansione"), ['text' => implode("\n", $this->auto1Lines())])->assertSessionHas('status');

        $fresh = $import->fresh();
        $this->assertSame('needs_review', $fresh->status->value);
        $this->assertSame('ocr_browser', $fresh->text_source);
        $this->assertSame('auto1', $fresh->parser);
        $this->assertSame('ZZ123ZZ', $fresh->fields['plate']['value']);
        $this->assertNull($fresh->error);

        $this->confirm($fresh, ['mode' => 'new', 'type' => 'car', 'make' => 'Fiat', 'vin' => self::VIN, 'plate' => 'ZZ123ZZ'])->assertRedirect();
        $this->post($this->url("/importazioni/{$import->id}/testo-scansione"), ['text' => implode("\n", $this->auto1Lines())])->assertSessionHas('error');
    }
}
