<?php

namespace App\Support\Validation;

/**
 * Normalizzazione e controlli leggeri per identificativi italiani. Restano stringhe:
 * mai conversione numerica (zeri iniziali, prefissi esteri).
 */
final class ItalianIds
{
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $clean = strtoupper(preg_replace('/[\s.\-]/', '', $value) ?? '');

        return $clean === '' ? null : $clean;
    }

    /**
     * Partita IVA: 11 cifre con cifra di controllo valida, eventualmente con prefisso IT;
     * per soggetti esteri prefisso paese di 2 lettere + 2–13 caratteri alfanumerici (controllo solo di formato).
     */
    public static function isValidVat(string $vat): bool
    {
        if (preg_match('/^(IT)?(\d{11})$/', $vat, $m)) {
            return self::luhnLikeVat($m[2]);
        }

        return (bool) preg_match('/^(?!IT)[A-Z]{2}[A-Z0-9]{2,13}$/', $vat);
    }

    /** Codice fiscale: 16 caratteri (persona fisica) o 11 cifre (soggetti diversi). Solo formato. */
    public static function isValidTaxCode(string $code): bool
    {
        return (bool) preg_match('/^([A-Z]{6}\d{2}[A-Z]\d{2}[A-Z]\d{3}[A-Z]|[A-Z0-9]{16}|\d{11})$/', $code);
    }

    private static function luhnLikeVat(string $digits): bool
    {
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $n = (int) $digits[$i];
            if ($i % 2 === 1) {
                $n *= 2;
                if ($n > 9) {
                    $n -= 9;
                }
            }
            $sum += $n;
        }

        return (10 - $sum % 10) % 10 === (int) $digits[10];
    }
}
