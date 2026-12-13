<?php

namespace App\Services\Imports\Ocr;

use App\Services\Imports\ImportException;

/** Adattatore OCR: riconosce il testo di un'immagine. Nessun invio a servizi esterni non approvati. */
interface OcrEngine
{
    public function name(): string;

    public function available(): bool;

    /** @throws ImportException */
    public function recognize(string $imagePath): string;
}
