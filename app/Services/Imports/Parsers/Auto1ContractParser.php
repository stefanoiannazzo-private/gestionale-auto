<?php

namespace App\Services\Imports\Parsers;

use App\Enums\VehicleType;

/**
 * Contratto di vendita AUTO1 («Contratto di Vendita Auto Usate - senza garanzie - e Fattura
 * Proforma / Conferma d'ordine»), il documento che il rivenditore riceve a ogni acquisto.
 *
 * Il testo arriva in ordini diversi secondo la fonte: dal PDF il valore segue l'etichetta
 * inglese, dalla scansione (OCR) spesso sta sulla stessa riga dell'etichetta italiana o tra le
 * due. Per questo ogni valore si cerca per forma nelle righe subito dopo la sua etichetta.
 * Regola dei parser: solo valori presenti nel testo, mai stimati.
 */
class Auto1ContractParser implements PurchaseDocumentParser
{
    public const SUPPLIER_NAME = 'AUTO1 Car Trade S.r.l.';

    public const SUPPLIER_VAT = 'IT04927460230';

    private const AMOUNT = '\d{1,3}(?:[.\s]?\d{3})*[,.]\d{2}';

    public function name(): string
    {
        return 'auto1';
    }

    public function supports(string $text): bool
    {
        $u = $this->upper($text);

        // Nelle scansioni «AUTO1» diventa spesso «AUTOI» o «AUTOL».
        return (bool) preg_match('/AUTO\s?[1IL!]/', $u)
            && (str_contains($u, 'CONTRATTO DI VENDITA AUTO USATE') || str_contains($u, 'SECOND-HAND CAR SALES CONTRACT')
                || (str_contains($u, 'MARCA / MODELLO') && str_contains($u, 'TELAIO / TARGA')));
    }

    public function parse(string $text): ParsedDocument
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn ($l) => $l !== ''));
        $upper = array_map(fn ($l) => $this->upper($l), $lines);
        $fields = [];
        $warnings = [];

        // Marca / Modello: «Fiat / Seicento 1.1 600». Nel PDF sta dopo l'etichetta; nelle scansioni può
        // trovarsi sulla stessa riga dell'etichetta inglese, quindi si cerca anche una marca nota seguita da «/».
        $mm = null;
        $makes = implode('|', array_map(fn ($x) => preg_quote($x, '/'), $this->knownMakes()));
        foreach ($lines as $line) {
            if (preg_match('/(?:^|\s)('.$makes.')\s*[\/|]\s*([A-Za-z0-9].*)$/iu', $line, $m) && ! preg_match('/^[A-Z0-9]{11,17}\b/', $m[2])) {
                $mm = [trim($m[1]), trim($m[2])];
                break;
            }
        }
        if ($mm === null) {
            // Marca non in elenco: la riga con «/» subito dopo l'etichetta, escluse etichette e righe del contratto.
            $makeModel = $this->after($lines, $upper, 'MARCA / MODELLO', fn ($l, $u) => ! preg_match('/BRAND|MODEL|TELAIO|TARGA|VIN|LICEN|DATE|IVA|VAT|^\d{3}\b|[A-Z0-9]{17}/', $u) && preg_match('/^[^\/]{2,30}\s*\/\s*\S.+$/u', $l), 12);
            if ($makeModel !== null && preg_match('/^(.+?)\s*\/\s*(.+)$/u', $makeModel, $m)) {
                $mm = [trim($m[1]), trim($m[2])];
            }
        }
        if ($mm !== null) {
            [$make, $rest] = $mm;
            foreach ($this->knownMakes() as $known) {
                if (mb_strtolower($known) === mb_strtolower($make)) {
                    $make = $known;
                }
            }
            $fields['make'] = $make;
            // La prima parola è il modello, il resto la versione: si corregge nella revisione se il modello ha più parole.
            $parts = preg_split('/\s+/u', $rest, 2) ?: [$rest];
            $fields['model'] = $parts[0];
            if (isset($parts[1]) && $parts[1] !== '') {
                $fields['version'] = $parts[1];
            }
        } else {
            $warnings[] = 'Marca e modello non trovati nel contratto: inseriscili a mano.';
        }

        // Telaio / Targa: «ZFA18700001265980 / DJ378RR», cercato in tutto il testo (forma inconfondibile).
        $vp = null;
        foreach ($upper as $u) {
            if (preg_match('/(?<![A-Z0-9])([A-Z0-9]{17})\s*[\/|]\s*([A-Z0-9][A-Z0-9 \-]{1,14}?)\s*$/', $u, $m)
                || preg_match('/(?<![A-Z0-9])([A-Z0-9]{17})\s*[\/|]\s*([A-Z0-9]{2}[A-Z0-9 \-]{1,12})/', $u, $m)) {
                $vp = $m;
                break;
            }
        }
        if ($vp !== null) {
            $vin = strtr($vp[1], ['O' => '0', 'I' => '1', 'Q' => '0']); // nel telaio non esistono O, I, Q: è l'OCR
            $fields['vin'] = $vin;
            $plate = preg_replace('/\s+/', '', trim($vp[2])) ?? '';
            if ($plate !== '') {
                $fields['plate'] = $plate;
                if (! preg_match('/^[A-Z]{2}\d{3}[A-Z]{2}$|^[A-Z]{2}\d{5}$/', $plate)) {
                    $warnings[] = "La targa letta ({$plate}) non ha il formato italiano: potrebbe essere estera o letta male, controllala.";
                }
            }
        } else {
            $warnings[] = 'Telaio e targa non trovati nel contratto: inseriscili a mano.';
        }

        // Lettura contachilometri: «122.781 km».
        $km = $this->after($lines, $upper, 'CONTACHILOMETRI', fn ($l, $u) => (bool) preg_match('/\d\s*KM\b/', $u), 12)
            ?? $this->after($lines, $upper, 'ODOMETER', fn ($l, $u) => (bool) preg_match('/\d\s*KM\b/', $u), 12);
        if ($km === null) {
            $all = array_values(array_filter($lines, fn ($l) => (bool) preg_match('/\d{1,3}(?:[.,]\d{3})+\s*km\b/i', $l)));
            $km = count($all) === 1 ? $all[0] : null; // nel contratto i km compaiono una sola volta
        }
        if ($km !== null && preg_match('/(\d{1,3}(?:[.,\s]\d{3})+|\d{1,7})\s*KM\b/', $this->upper($km), $m)) {
            $fields['mileage_km'] = (int) preg_replace('/\D/', '', $m[1]);
        }

        // Anno di prima immatricolazione (gg.mm.aaaa): «03.07.2007».
        $isDate = fn ($l, $u) => $this->date($l) !== null;
        $reg = $this->after($lines, $upper, 'IMMATRICOLAZIONE', $isDate, 12) ?? $this->after($lines, $upper, 'FIRST REGISTRATION', $isDate, 12);
        if ($reg !== null && ($d = $this->date($reg)) !== null) {
            $fields['registration_year'] = (int) substr($d, 0, 4);
            $fields['registration_month'] = (int) substr($d, 5, 2);
        }

        // Data del contratto = data di acquisto («Data / Date 26.10.2026»).
        $date = $this->after($lines, $upper, 'DATA / DATE', fn ($l, $u) => $this->date($l) !== null, 2);
        if ($date !== null && ($d = $this->date($date)) !== null) {
            $fields['purchase_date'] = $d;
        }

        // Righe del contratto: «001 Veicolo Car FE34189 M 133,00».
        $items = [];
        foreach ($lines as $line) {
            // Nelle scansioni il codice IVA può essere letto male («Ù», «|») o mancare insieme all'importo.
            if (preg_match('/^(\d{3})\.?\s+\*?\s*(.+?)\s+([A-Z]{2}\d{3,})\b(?:\s+(\S{1,2}))?(?:\s+('.self::AMOUNT.'))?\s*$/u', $line, $m)) {
                $key = $m[4] ?? '';
                $amount = $m[5] ?? '';
                if ($amount === '' && preg_match('/^'.self::AMOUNT.'$/', $key)) {
                    [$key, $amount] = ['', $key];
                }
                // La stessa riga può comparire più volte (più letture della scansione): vince quella con l'importo.
                if (isset($items[$m[1]]) && ($items[$m[1]]['amount_cents'] !== null || $amount === '')) {
                    continue;
                }
                $items[$m[1]] = [
                    'code' => $m[1],
                    'description' => $this->italian(trim($m[2])),
                    'stock_id' => $m[3],
                    'vat_key' => in_array($key, ['R', 'M', 'I', 'N'], true) ? $key : null,
                    'amount_cents' => $amount !== '' ? $this->cents($amount) : null,
                    'vehicle' => (bool) preg_match('/^VEICOLO\b/i', trim($m[2])),
                ];
            }
        }

        $items = array_values($items);
        $vehicleItem = null;
        foreach ($items as $it) {
            if ($it['vehicle']) {
                $vehicleItem = $it;
                break;
            }
        }
        if ($vehicleItem !== null) {
            if ($vehicleItem['amount_cents'] !== null) {
                $fields['purchase_price_cents'] = $vehicleItem['amount_cents'];
            } else {
                $warnings[] = 'Prezzo del veicolo non leggibile: inseriscilo a mano.';
            }
            if (preg_match('/VEICOLO\s+(CAR|AUTO)\b/i', $vehicleItem['description'])) {
                $fields['type'] = VehicleType::Car->value;
            } elseif (preg_match('/VEICOLO\s+(MOTO|MOTORBIKE|MOTORCYCLE)\b/i', $vehicleItem['description'])) {
                $fields['type'] = VehicleType::Motorcycle->value;
            }
        } else {
            $warnings[] = 'Prezzo del veicolo non trovato nelle righe del contratto: inseriscilo a mano.';
        }

        $fees = array_values(array_filter($items, fn ($it) => ! $it['vehicle']));
        $unread = array_filter($fees, fn ($f) => $f['amount_cents'] === null);
        if ($unread !== []) {
            $warnings[] = 'Importo non leggibile per: '.implode(', ', array_column($unread, 'description')).'. Controlla le commissioni sul documento.';
        }
        $sum = array_sum(array_column($items, 'amount_cents'));
        $total = $this->total($lines, $upper);
        if ($total !== null && $items !== [] && $total !== $sum) {
            $warnings[] = 'Il totale del contratto ('.$this->euro($total).' €) non corrisponde alla somma delle righe lette ('.$this->euro($sum).' €): qualche riga potrebbe mancare, controlla.';
        }

        $order = null;
        foreach ($upper as $u) {
            if (preg_match('/ORDER\s*NO\.?\s*:?\s*([A-Z]{3,}\d{5,})/', $u, $m) || preg_match('/\b(IT[A-Z]{2,4}\d{6,})\b/', $u, $m)) {
                $order = $m[1];
                break;
            }
        }

        $details = [
            'kind' => 'auto1',
            'title' => 'Contratto di acquisto AUTO1',
            'supplier' => ['name' => self::SUPPLIER_NAME, 'vat_number' => self::SUPPLIER_VAT],
            'order_number' => $order,
            'stock_id' => $vehicleItem['stock_id'] ?? ($items[0]['stock_id'] ?? null),
            'vehicle_vat_key' => $vehicleItem['vat_key'] ?? null,
            'vehicle_cents' => $vehicleItem['amount_cents'] ?? null,
            'fees' => array_map(fn ($f) => ['description' => $f['description'], 'vat_key' => $f['vat_key'], 'amount_cents' => $f['amount_cents']], $fees),
            'fees_cents' => array_sum(array_column($fees, 'amount_cents')),
            'total_cents' => $total ?? ($items !== [] ? $sum : null),
        ];

        return new ParsedDocument($fields, $warnings, $details);
    }

    /**
     * Prima riga che soddisfa $accept, cercata nella riga dell'etichetta (dopo l'etichetta) e nelle $window righe seguenti.
     *
     * @param  list<string>  $lines
     * @param  list<string>  $upper
     */
    private function after(array $lines, array $upper, string $label, callable $accept, int $window = 5): ?string
    {
        foreach ($upper as $i => $u) {
            $pos = mb_strpos($u, $label);
            if ($pos === false) {
                continue;
            }
            $rest = trim(mb_substr($lines[$i], $pos + mb_strlen($label)), " :\t");
            $rest = trim(preg_replace('/^\([^)]*\)\s*:?/u', '', $rest) ?? $rest); // «(gg.mm.aaaa):»
            if ($rest !== '' && $accept($rest, $this->upper($rest))) {
                return $rest;
            }
            for ($j = $i + 1; $j <= min($i + $window, count($lines) - 1); $j++) {
                if ($accept($lines[$j], $upper[$j])) {
                    return $lines[$j];
                }
            }
        }

        return null;
    }

    private function date(string $s): ?string
    {
        if (preg_match('/\b(\d{1,2})[.\/\-](\d{1,2})[.\/\-](\d{4})\b/', $s, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        return null;
    }

    /** @param  list<string>  $lines @param  list<string>  $upper */
    private function total(array $lines, array $upper): ?int
    {
        foreach ($upper as $i => $u) {
            if (! str_contains($u, 'TOTALE')) {
                continue;
            }
            // Il numero sta sulla stessa riga, subito dopo o subito prima (secondo la fonte del testo).
            foreach ([$i, $i + 1, $i + 2, $i - 1] as $j) {
                if (isset($lines[$j]) && preg_match('/^(?:.*?€\s*)?('.self::AMOUNT.')\s*$/u', $lines[$j], $m)) {
                    return $this->cents($m[1]);
                }
            }
        }

        return null;
    }

    private function cents(string $amount): int
    {
        $a = preg_replace('/\s/', '', $amount) ?? $amount;
        $a = preg_replace('/[.,](\d{2})$/', '#$1', $a) ?? $a; // separatore dei decimali
        $a = str_replace(['.', ','], '', $a);

        return (int) str_replace('#', '', $a);
    }

    private function euro(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.');
    }

    /** «Servizi di gestione documentale Document Handling Fee» → «Servizi di gestione documentale». */
    private function italian(string $description): string
    {
        $u = $this->upper($description);
        foreach (['DOCUMENTALE' => 'Servizi di gestione documentale', 'GESTIONE AUTO' => 'Servizi di gestione auto', 'ASTA' => "Commissione per l'asta", 'TRASPORTO' => 'Trasporto'] as $key => $label) {
            if (str_contains($u, $key) && ! str_starts_with($u, 'VEICOLO')) {
                return $label;
            }
        }
        $d = preg_replace('/\s+[A-Z][a-z]+(?:\s+[A-Z][a-z]+)*\s+Fee$/u', '', $description) ?? $description;
        $d = preg_replace('/\s+Car$/u', '', $d) ?? $d; // «Veicolo Car» resta «Veicolo Car» solo per il tipo

        return $d === 'Veicolo' ? $description : str_replace('l asta', "l'asta", $d);
    }

    /** @return list<string> marche note, per riconoscere «Marca / Modello» nelle scansioni */
    private function knownMakes(): array
    {
        $all = [...config('vehicles.default_makes.car', []), ...config('vehicles.default_makes.motorcycle', []), 'Citroen', 'Mercedes', 'Volkswagen', 'Alfa', 'Lancia'];

        return array_values(array_unique($all));
    }

    private function upper(string $s): string
    {
        return mb_strtoupper(str_replace(['’', '‘'], "'", $s));
    }
}
