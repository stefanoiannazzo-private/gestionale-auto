<?php

namespace App\Services\Imports\Parsers;

final class ParsedDocument
{
    /**
     * @param  array<string, string|int>  $fields  solo i valori effettivamente trovati nel testo
     * @param  list<string>  $warnings
     */
    public function __construct(
        public readonly array $fields,
        public readonly array $warnings = [],
    ) {}
}
