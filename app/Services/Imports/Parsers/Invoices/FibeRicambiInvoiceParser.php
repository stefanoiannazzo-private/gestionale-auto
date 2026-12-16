<?php

namespace App\Services\Imports\Parsers\Invoices;

/**
 * Fattura di FI.BE. Ricambi (programma Danea Easyfatt): fattura di fine mese in cui ogni gruppo
 * di righe è preceduto dalla targa del veicolo a cui i pezzi sono destinati, es. «ED418CM VW».
 *
 * Dal testo del PDF ogni riga arriva così (colonne in un ordine diverso da quello stampato):
 *   descrizione · quantità e unità · € listino [sconto] · € importo + aliquota IVA + codice · € prezzo
 *   «SILENT BLOCK 1pz € 31,00 € 31,0022TD410W € 31,00»
 * Una descrizione su più righe arriva prima della riga con i numeri. Le righe a zero con una targa
 * aprono un nuovo gruppo; le righe prima della prima targa restano senza veicolo.
 */
class FibeRicambiInvoiceParser implements SupplierInvoiceParser
{
    private const AMOUNT = '\d{1,3}(?:\.\d{3})*,\d{2}';

    private const PLATE = '/^([A-Z]{2})\s?(\d{3})\s?([A-Z]{2})(?![A-Z0-9])\s*(.*)$|^([A-Z]{2})\s?(\d{5})(?![A-Z0-9])\s*(.*)$/u';

    public function name(): string
    {
        return 'fibe_ricambi';
    }

    public function supports(string $text): bool
    {
        $u = mb_strtoupper($text);

        return str_contains($u, 'FI.BE. RICAMBI') || str_contains($u, 'FIBERICAMBI') || str_contains($u, '12658920017');
    }

    public function parse(string $text): ParsedInvoice
    {
        $lines = array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/\s+/u', ' ', $l) ?? $l), explode("\n", $text)), fn ($l) => $l !== ''));
        $warnings = [];
        $a = self::AMOUNT;
        $row = '/^(?<desc>.*?)\s*(?<qty>\d+(?:,\d+)?)\s*(?<unit>[A-Za-z]{1,3})?\s*€\s*(?<list>'.$a.')(?<disc>\d+(?:[+,]\d+)*\s*%?)?\s*€\s*(?<amount>'.$a.')(?<vat>22|10|5|4|0)(?<code>.*?)\s*€\s*(?<price>'.$a.')$/u';

        $items = [];
        $plate = null;
        $plateNote = null;
        $buffer = [];
        foreach ($lines as $line) {
            if (preg_match($row, $line, $m)) {
                $desc = trim(implode(' ', [...$buffer, trim($m['desc'])]));
                $buffer = [];
                $amount = $this->cents($m['amount']);
                if ($amount === 0 && $this->cents($m['price']) === 0) {
                    // Riga a zero: intestazione di un gruppo («EW672VN YARIS») oppure riga vuota.
                    if (($p = $this->plate($desc)) !== null) {
                        [$plate, $plateNote] = $p;
                    }

                    continue;
                }
                $code = trim($m['code']);
                $items[] = [
                    'code' => $code !== '' ? $code : null,
                    'description' => $desc !== '' ? $desc : ($code !== '' ? $code : 'Articolo senza descrizione'),
                    'quantity' => $m['qty'],
                    'unit' => ($m['unit'] ?? '') !== '' ? mb_strtolower($m['unit']) : null,
                    'list_price_cents' => $this->cents($m['list']),
                    'discount' => trim($m['disc'] ?? '') !== '' ? trim($m['disc']) : null,
                    'unit_price_cents' => $this->cents($m['price']),
                    'amount_cents' => $amount,
                    'vat_rate_bp' => (int) $m['vat'] * 100,
                    'plate' => $plate,
                    'plate_note' => $plateNote,
                ];

                continue;
            }
            if (($p = $this->plate($line)) !== null) {
                [$plate, $plateNote] = $p;
                $buffer = [];

                continue;
            }
            // Pezzo di descrizione su più righe: tutto maiuscolo, senza importi.
            if (! str_contains($line, '€') && preg_match('/\p{Lu}/u', $line) && ! preg_match('/\p{Ll}/u', $line) && mb_strlen($line) <= 80) {
                $buffer = [...array_slice($buffer, -2), $line];
            } else {
                $buffer = [];
            }
        }

        foreach ($items as $it) {
            $qty = (float) str_replace(',', '.', $it['quantity']);
            if (abs((int) round($qty * $it['unit_price_cents']) - $it['amount_cents']) > 1) {
                $warnings[] = "Riga «{$it['description']}»: quantità per prezzo non dà l'importo letto. Controllala sulla fattura.";
            }
        }

        [$net, $vat, $total] = $this->totals($lines);
        $sum = array_sum(array_column($items, 'amount_cents'));
        if ($items === []) {
            $warnings[] = 'Nessuna riga letta: il documento non sembra una fattura FI.BE. Ricambi in PDF.';
        } elseif ($net !== null && $sum !== $net) {
            $warnings[] = 'La somma delle righe lette ('.$this->euro($sum).' €) non corrisponde al totale imponibile della fattura ('.$this->euro($net).' €): qualche riga potrebbe mancare.';
        }
        if ($net !== null && $vat !== null && $total !== null && $net + $vat !== $total) {
            $warnings[] = 'Imponibile più IVA non corrisponde al totale del documento: controlla i totali.';
        }
        if ($items !== [] && array_filter($items, fn ($i) => $i['plate'] !== null) === []) {
            $warnings[] = 'Nella fattura non ho trovato targhe: le righe non vengono collegate a nessun veicolo.';
        }

        $supplierName = null;
        foreach ($lines as $l) {
            if (preg_match('/FI\.?\s?BE\.?\s+RICAMBI.*$/iu', $l, $m)) {
                $supplierName = trim($m[0]);
                break;
            }
        }
        $vatNumber = preg_match('/C\.\s?F\.\s?\/\s?P\.\s?IVA\s*(\d{11})/iu', $text, $m) ? $m[1] : null;

        [$number, $date] = $this->numberAndDate($lines);
        if ($number === null || $date === null) {
            $warnings[] = 'Numero o data della fattura non trovati: controllali sulla fattura.';
        }

        return new ParsedInvoice(['name' => $supplierName, 'vat_number' => $vatNumber], $number, $date, $items, $net, $vat, $total, $warnings);
    }

    /** @return array{0: string, 1: ?string}|null targa normalizzata e nota (es. il modello) */
    private function plate(string $line): ?array
    {
        if (! preg_match(self::PLATE, mb_strtoupper(trim($line)), $m)) {
            return null;
        }
        if (($m[1] ?? '') !== '') {
            $note = trim($m[4] ?? '');

            return [$m[1].$m[2].$m[3], $note !== '' ? $note : null];
        }
        $note = trim($m[7] ?? '');

        return [$m[5].$m[6], $note !== '' ? $note : null];
    }

    /** @param list<string> $lines @return array{0: ?string, 1: ?string} numero e data (Y-m-d) */
    private function numberAndDate(array $lines): array
    {
        $number = $date = null;
        foreach ($lines as $l) {
            if ($number === null && preg_match('/^n\.\s?([A-Z0-9\/\-]{1,20})(?:\s*del\s*(\d{2})\/(\d{2})\/(\d{4}))?\b/iu', $l, $m) && ! str_contains($l, '679/2016')) {
                $number = $m[1];
                if (! empty($m[4])) {
                    $date = "{$m[4]}-{$m[3]}-{$m[2]}";
                }
            }
            if ($date === null && preg_match('/^del\s*(\d{2})\/(\d{2})\/(\d{4})\b/iu', $l, $m)) {
                $date = "{$m[3]}-{$m[2]}-{$m[1]}";
            }
        }
        if ($date !== null && ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            $date = null;
        }

        return [$number, $date];
    }

    /** @param list<string> $lines @return array{0: ?int, 1: ?int, 2: ?int} imponibile, IVA, totale */
    private function totals(array $lines): array
    {
        $a = self::AMOUNT;
        $net = $vat = $total = null;
        foreach ($lines as $i => $l) {
            if ($total === null && preg_match('/TOT\.?\s*DOCUMENTO\s*€\s*('.$a.')/iu', $l, $m)) {
                $total = $this->cents($m[1]);
            }
            if ($net === null && preg_match('/TOT\.?\s*IMPONIBILE/iu', $l)) {
                if (preg_match('/€\s*('.$a.')/u', $l, $m)) {
                    $net = $this->cents($m[1]);
                } else {
                    // Etichette impilate («Tot. imponibile», «Tot. Iva») e poi i due importi nello stesso ordine.
                    $found = [];
                    foreach (array_slice($lines, $i + 1, 6) as $next) {
                        if (preg_match('/^€\s*('.$a.')$/u', $next, $m)) {
                            $found[] = $this->cents($m[1]);
                        }
                        if (count($found) === 2) {
                            break;
                        }
                    }
                    $net = $found[0] ?? null;
                    $vat = $found[1] ?? null;
                }
            }
            if ($vat === null && preg_match('/TOT\.?\s*IVA\s*€\s*('.$a.')/iu', $l, $m)) {
                $vat = $this->cents($m[1]);
            }
        }

        return [$net, $vat, $total];
    }

    private function cents(string $amount): int
    {
        return (int) str_replace(['.', ','], ['', ''], $amount);
    }

    private function euro(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.');
    }
}
