<?php

namespace App\Services\Imports\Ocr;

use App\Services\Imports\ImportException;

/** OCR non configurato: le scansioni vanno compilate a mano. */
class NullOcr implements OcrEngine
{
    public function name(): string
    {
        return 'none';
    }

    public function available(): bool
    {
        return false;
    }

    public function recognize(string $imagePath): string
    {
        throw new ImportException('Lettura automatica delle scansioni non attiva.');
    }
}
