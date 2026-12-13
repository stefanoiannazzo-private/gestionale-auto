<?php

namespace App\Services\Imports;

final class ExtractedText
{
    /** @param  list<string>  $warnings */
    public function __construct(
        public readonly string $text,
        public readonly string $source, // pdf_text | ocr | none
        public readonly array $warnings = [],
    ) {}
}
