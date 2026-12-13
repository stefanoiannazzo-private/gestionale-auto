<?php

namespace App\Support;

use InvalidArgumentException;

/** Importi in euro ↔ centesimi interi (D-007). Nessun float nei calcoli. */
final class Money
{
    /**
     * Interpreta un importo scritto all'italiana o con punto decimale:
     * "12.500,50", "12500,5", "12500", "12500.50", "12.500" (migliaia) → centesimi.
     */
    public static function parse(?string $value): ?int
    {
        $v = str_replace([' ', '€', "\u{00A0}"], '', trim((string) $value));
        if ($v === '') {
            return null;
        }

        if (str_contains($v, ',')) {
            if (! preg_match('/^\d{1,3}(\.\d{3})*,\d{1,2}$|^\d+,\d{1,2}$/', $v)) {
                throw new InvalidArgumentException('Importo non valido.');
            }
            [$int, $dec] = explode(',', str_replace('.', '', $v));
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $v)) {
            [$int, $dec] = [str_replace('.', '', $v), '0'];
        } elseif (preg_match('/^\d+(\.\d{1,2})?$/', $v)) {
            [$int, $dec] = array_pad(explode('.', $v), 2, '0');
        } else {
            throw new InvalidArgumentException('Importo non valido.');
        }

        if (strlen(ltrim($int, '0')) > 10) {
            throw new InvalidArgumentException('Importo troppo grande.');
        }

        return (int) $int * 100 + (int) str_pad($dec, 2, '0');
    }

    public static function isValid(?string $value): bool
    {
        try {
            self::parse($value);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /** Centesimi → "12500,50" (per i campi dei form). */
    public static function toInput(?int $cents): string
    {
        if ($cents === null) {
            return '';
        }

        return intdiv($cents, 100).','.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Centesimi → "€ 12.500,50". */
    public static function format(?int $cents): ?string
    {
        if ($cents === null) {
            return null;
        }

        $abs = abs($cents);

        return ($cents < 0 ? '− € ' : '€ ').number_format(intdiv($abs, 100), 0, ',', '.').','.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }
}
