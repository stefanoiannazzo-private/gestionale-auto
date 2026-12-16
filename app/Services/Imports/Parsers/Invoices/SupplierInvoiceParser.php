<?php

namespace App\Services\Imports\Parsers\Invoices;

/**
 * Interpreta il testo della fattura di un fornitore, un layout per classe. Regola dei parser:
 * solo valori presenti nel testo, mai stimati; ciò che non torna diventa un avviso.
 */
interface SupplierInvoiceParser
{
    public function name(): string;

    /** Il testo somiglia a questo layout? Se no, si avvisa che il tipo scelto potrebbe essere sbagliato. */
    public function supports(string $text): bool;

    public function parse(string $text): ParsedInvoice;
}
