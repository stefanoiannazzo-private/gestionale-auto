<?php

namespace App\Services\Imports\Parsers;

/**
 * Interpreta il testo di un documento d'acquisto. Regola: restituire solo valori presenti nel
 * testo; un campo non trovato resta assente, mai stimato o inventato.
 */
interface PurchaseDocumentParser
{
    public function name(): string;

    public function supports(string $text): bool;

    public function parse(string $text): ParsedDocument;
}
