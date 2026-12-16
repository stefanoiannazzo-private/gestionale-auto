<?php

namespace App\Services\Imports\Parsers\Invoices;

/**
 * Fattura letta. Importi in centesimi, aliquote in centesimi di punto (2200 = 22%).
 *
 * @phpstan-type Line array{code: ?string, description: string, quantity: string, unit: ?string, unit_price_cents: int, discount: ?string, amount_cents: int, vat_rate_bp: ?int, plate: ?string, plate_note: ?string}
 */
final class ParsedInvoice
{
    /**
     * @param  array{name: ?string, vat_number: ?string}  $supplier
     * @param  list<array<string, mixed>>  $lines
     * @param  list<string>  $warnings
     */
    public function __construct(
        public readonly array $supplier,
        public readonly ?string $number,
        public readonly ?string $date,
        public readonly array $lines,
        public readonly ?int $netCents,
        public readonly ?int $vatCents,
        public readonly ?int $totalCents,
        public readonly array $warnings = [],
    ) {}

    /** @return array<string, mixed> forma salvata in document_imports.details */
    public function toDetails(string $title): array
    {
        return [
            'title' => $title,
            'supplier' => $this->supplier,
            'number' => $this->number,
            'date' => $this->date,
            'lines' => $this->lines,
            'net_cents' => $this->netCents,
            'vat_cents' => $this->vatCents,
            'total_cents' => $this->totalCents,
        ];
    }
}
