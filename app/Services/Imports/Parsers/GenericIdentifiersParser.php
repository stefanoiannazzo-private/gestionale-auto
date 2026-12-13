<?php

namespace App\Services\Imports\Parsers;

/**
 * Riconoscimento generico, NON tarato sul documento reale del rivenditore (F7.4 in attesa del
 * campione). Cerca solo identificativi dal formato standard: telaio (17 caratteri), targa
 * italiana, chilometri accanto a «km», data di prima immatricolazione con la sua etichetta.
 * Se trova più valori diversi per lo stesso campo non sceglie: lo segnala.
 */
class GenericIdentifiersParser implements PurchaseDocumentParser
{
    public function name(): string
    {
        return 'generico';
    }

    public function supports(string $text): bool
    {
        return true;
    }

    public function parse(string $text): ParsedDocument
    {
        $upper = mb_strtoupper($text);
        $fields = [];
        $warnings = [];

        $pick = function (string $field, string $label, array $values) use (&$fields, &$warnings): void {
            $values = array_values(array_unique($values));
            if (count($values) === 1) {
                $fields[$field] = $values[0];
            } elseif (count($values) > 1) {
                $warnings[] = "Trovati più valori per {$label} (".implode(', ', array_slice($values, 0, 4)).'): scegli tu quello giusto.';
            }
        };

        // Telaio: 17 caratteri senza I, O, Q, con lettere e cifre.
        preg_match_all('/\b[A-HJ-NPR-Z0-9]{17}\b/', $upper, $m);
        $pick('vin', 'il telaio', array_filter($m[0], fn ($v) => preg_match('/\d/', $v) && preg_match('/[A-Z]/', $v)));

        // Targa italiana: auto AA 000 AA, moto AA 00000.
        preg_match_all('/\b([A-HJ-NPR-Z]{2})\s?(\d{3})\s?([A-HJ-NPR-Z]{2})\b|\b([A-HJ-NPR-Z]{2})\s?(\d{5})\b/', $upper, $m, PREG_SET_ORDER);
        $pick('plate', 'la targa', array_map(fn ($x) => ($x[1] ?? '') !== '' ? "{$x[1]}{$x[2]}{$x[3]}" : "{$x[4]}{$x[5]}", $m));

        // Chilometri: solo con l'indicazione «km» o «chilometri» accanto.
        $km = [];
        preg_match_all('/(?:\bKM\b|CHILOMETR\w*|PERCORRENZA)\s*[:.]?\s*(\d{1,3}(?:[.\s]\d{3})+|\d{1,7})\b/u', $upper, $m1);
        preg_match_all('/\b(\d{1,3}(?:[.\s]\d{3})+|\d{1,7})\s*KM\b/u', $upper, $m2);
        foreach ([...$m1[1], ...$m2[1]] as $v) {
            $km[] = (int) preg_replace('/\D/', '', $v);
        }
        $pick('mileage_km', 'i chilometri', $km);

        // Prima immatricolazione: data accanto all'etichetta.
        preg_match_all('/IMMATRICOLAZIONE\D{0,25}(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})/u', $upper, $m, PREG_SET_ORDER);
        $dates = array_filter(array_map(fn ($x) => checkdate((int) $x[2], (int) $x[1], (int) $x[3]) ? sprintf('%04d-%02d', $x[3], $x[2]) : null, $m));
        $pick('registration', 'la data di immatricolazione', $dates);
        if (isset($fields['registration'])) {
            [$y, $mo] = explode('-', (string) $fields['registration']);
            $fields['registration_year'] = (int) $y;
            $fields['registration_month'] = (int) $mo;
            unset($fields['registration']);
        }

        return new ParsedDocument($fields, $warnings);
    }
}
