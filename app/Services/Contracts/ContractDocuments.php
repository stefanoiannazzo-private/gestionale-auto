<?php

namespace App\Services\Contracts;

use App\Enums\WorkOrderStatus;
use App\Models\ConditionReport;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\StockEntry;
use App\Models\TenantSetting;
use App\Models\WorkOrder;
use App\Support\Tenancy\TenantStorage;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Produce i PDF di stato d'uso e contratto dai dati del gestionale. Nessuna risorsa remota:
 * il logo del tenant è letto dal disco privato e incorporato.
 */
class ContractDocuments
{
    public function __construct(private readonly TenantStorage $storage) {}

    /** PDF dello stato d'uso da solo (scheda veicolo): data e acquirente restano da compilare a mano. */
    public function conditionReportPdf(StockEntry $entry, ConditionReport $report): string
    {
        return $this->render('pdf.stato-uso', [
            ...$this->conditionData($entry, $report),
            'company' => $this->company(),
            'date' => null,
        ]);
    }

    /** Contratto completo: proposta d'acquisto seguita dallo stato d'uso del veicolo venduto. */
    public function contractPdf(Sale $sale, ConditionReport $report): string
    {
        $sale->loadMissing(['customer.addresses', 'stockEntry.vehicle.make', 'stockEntry.vehicle.model']);
        $entry = $sale->stockEntry;
        $v = $entry->vehicle;
        $c = $sale->customer;
        $fmt = fn (?int $cents) => number_format(((int) $cents) / 100, 2, ',', '.');

        return $this->render('pdf.contratto', [
            ...$this->conditionData($entry, $report),
            'company' => $this->company(),
            'date' => ($sale->sale_date ?? now())->format('d/m/Y'),
            'buyer' => $this->buyer($c),
            'vehicle' => [
                ...$this->conditionData($entry, $report)['vehicle'],
                'title' => trim(implode(' ', array_filter([$v->make?->name, $v->model?->name, $v->version]))) ?: $entry->displayTitle(),
            ],
            'terms' => [
                'accessories' => array_map(fn (array $i) => [
                    'description' => $i['description'],
                    'amount' => $fmt($i['cents']),
                ], $sale->accessoryItems()),
                'trade_in_description' => $sale->trade_in_description,
            ],
            'money' => [
                'price' => $fmt($sale->final_price_cents),
                'transfer_fee' => $fmt($sale->transfer_fee_cents),
                'consulting' => $fmt($sale->consulting_cents),
                'trade_in' => $fmt($sale->trade_in_value_cents),
                'total' => $fmt($sale->contractTotalCents()),
                'deposit' => $fmt($sale->deposit_cents),
                'balance' => $fmt($sale->balanceDueCents()),
            ],
        ]);
    }

    /** Lavorazioni completate del ciclo, nel formato usato nella sezione NOTE. @return list<string> */
    public function worksFor(StockEntry $entry): array
    {
        return WorkOrder::query()->where('stock_entry_id', $entry->id)
            ->where('status', WorkOrderStatus::Completed->value)
            ->orderBy('completed_on')->orderBy('id')->get()
            ->map(fn (WorkOrder $w) => trim($w->description).($w->completed_on ? ' ('.$w->completed_on->format('d/m/Y').')' : ''))
            ->values()->all();
    }

    /** @return array<string, mixed> */
    private function conditionData(StockEntry $entry, ConditionReport $report): array
    {
        $entry->loadMissing(['vehicle.make', 'vehicle.model']);
        $v = $entry->vehicle;
        $first = $v->registration_year ? ($v->registration_month ? sprintf('%02d/%d', $v->registration_month, $v->registration_year) : (string) $v->registration_year) : null;

        return [
            'vehicle' => [
                'make' => $v->make?->name,
                'model' => trim(implode(' ', array_filter([$v->model?->name, $v->version]))) ?: null,
                'fuel' => $v->fuel?->label(),
                'plate' => $v->plate,
                'km' => $entry->mileage_km !== null ? number_format($entry->mileage_km, 0, ',', '.') : null,
                'first_registration' => $first,
            ],
            'report' => $report->only(['revision_due', 'bodywork', 'glass', 'tyres', 'interior', 'engine_grade', 'gearbox_grade', 'differential_grade', 'notes']),
            'works' => $this->worksFor($entry),
        ];
    }

    /** @return array<string, mixed> */
    private function buyer(Customer $c): array
    {
        $address = $c->address($c->primaryAddressType());
        $company = $c->kind->value === 'company';

        return [
            'name' => $c->displayName(),
            'company' => $company,
            'birth_place' => $company ? null : $c->birth_place,
            'birth_date' => $company ? null : $c->birth_date?->format('d/m/Y'),
            'phone' => $c->phone,
            'tax_code' => $c->tax_code,
            'vat' => $company ? $c->vat_number : null,
            'address' => $address?->oneLine(),
        ];
    }

    /** @return array<string, ?string> */
    private function company(): array
    {
        $s = TenantSetting::current();
        $cityLine = trim(implode(' ', array_filter([$s->address_city, $s->address_postal_code])));

        return [
            'name' => $s->legal_name ?: ($s->display_name ?: ''),
            'address' => trim(implode(' ', array_filter([$s->address_street, $cityLine]))) ?: null,
            'city' => $s->address_city,
            'vat' => $s->vat_number,
            'iban' => $s->iban,
            'logo' => $this->logo($s->logo_path),
        ];
    }

    /** Logo come data URI PNG/JPEG (WebP convertito in PNG, se GD lo supporta). */
    private function logo(?string $path): ?string
    {
        if (! $path || ! $this->storage->owns($path) || ! $this->storage->disk()->exists($path)) {
            return null;
        }
        $bytes = (string) $this->storage->disk()->get($path);
        $type = @getimagesizefromstring($bytes)[2] ?? null;
        if ($type === IMAGETYPE_WEBP) {
            if (! function_exists('imagecreatefromstring') || ! ($img = @imagecreatefromstring($bytes))) {
                return null;
            }
            imagesavealpha($img, true);
            ob_start();
            imagepng($img);
            $bytes = (string) ob_get_clean();
            $type = IMAGETYPE_PNG;
        }

        return match ($type) {
            IMAGETYPE_PNG => 'data:image/png;base64,'.base64_encode($bytes),
            IMAGETYPE_JPEG => 'data:image/jpeg;base64,'.base64_encode($bytes),
            default => null,
        };
    }

    /** @param array<string, mixed> $data */
    private function render(string $view, array $data): string
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('tempDir', sys_get_temp_dir());
        $options->set('fontCache', storage_path('framework/cache'));
        $options->set('chroot', [base_path('vendor/dompdf/dompdf')]);

        $pdf = new Dompdf($options);
        $pdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }
}
