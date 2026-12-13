<?php

namespace App\Services\Imports\Ocr;

use App\Services\Imports\ImportException;
use Illuminate\Support\Facades\Process;

/** Tesseract installato sul server: il documento non lascia la macchina. */
class TesseractOcr implements OcrEngine
{
    public function name(): string
    {
        return 'tesseract';
    }

    public function available(): bool
    {
        return Process::timeout(10)->run([config('imports.ocr.tesseract_binary'), '--version'])->successful();
    }

    public function recognize(string $imagePath): string
    {
        $result = Process::timeout(config('imports.ocr.timeout_seconds'))
            ->run([config('imports.ocr.tesseract_binary'), $imagePath, 'stdout', '-l', config('imports.ocr.languages')]);
        if (! $result->successful()) {
            throw new ImportException('Il servizio di lettura delle scansioni non ha risposto.');
        }

        return $result->output();
    }
}
