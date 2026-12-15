<?php

namespace App\Services\Imports\Parsers;

final class ParsedDocument
{
    /**
     * @param  array<string, string|int>  $fields  solo i valori effettivamente trovati nel testo
     * @param  list<string>  $warnings
     * @param  array<string, mixed>|null  $details  dati del documento che non sono campi della scheda (fornitore, righe, totale)
     */
    public function __construct(
        public readonly array $fields,
        public readonly array $warnings = [],
        public readonly ?array $details = null,
    ) {}
}
