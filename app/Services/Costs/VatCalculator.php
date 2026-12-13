<?php

namespace App\Services\Costs;

use App\Enums\VatMode;
use InvalidArgumentException;

/**
 * Convenzione unica dell'importo inserito (mai interpretato in due modi):
 * - Costo + IVA: l'importo è l'imponibile; IVA = imponibile × aliquota, arrotondata half-up al centesimo.
 * - Costo senza IVA: l'importo è il totale; nessuna IVA aggiunta, nessuna causale fiscale attribuita.
 * L'arrotondamento è per singola voce; i totali sono somme di voci già arrotondate (D-007).
 */
final class VatCalculator
{
    /**
     * @return array{net_cents: int, vat_cents: int, total_cents: int, vat_rate_bp: ?int}
     */
    public static function compute(int $amountCents, VatMode $mode, ?int $rateBp): array
    {
        if ($amountCents < 0) {
            throw new InvalidArgumentException('Importo negativo.');
        }

        if ($mode === VatMode::NoVat) {
            return ['net_cents' => $amountCents, 'vat_cents' => 0, 'total_cents' => $amountCents, 'vat_rate_bp' => null];
        }

        if ($rateBp === null || $rateBp < 0 || $rateBp > 10000) {
            throw new InvalidArgumentException('Aliquota IVA non valida.');
        }

        $vat = intdiv($amountCents * $rateBp + 5000, 10000);

        return ['net_cents' => $amountCents, 'vat_cents' => $vat, 'total_cents' => $amountCents + $vat, 'vat_rate_bp' => $rateBp];
    }

    public static function rateLabel(?int $rateBp): ?string
    {
        if ($rateBp === null) {
            return null;
        }

        return rtrim(rtrim(number_format($rateBp / 100, 2, ',', ''), '0'), ',').'%';
    }
}
