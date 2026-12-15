<?php

namespace App\Services\Imports;

use App\Services\Imports\Ocr\OcrEngine;
use Illuminate\Support\Facades\Process;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;

/**
 * Estrae il testo in locale: testo incorporato dei PDF, altrimenti OCR se configurato.
 * Un documento senza testo leggibile non produce dati: si compila a mano.
 */
class TextExtractor
{
    public function __construct(private readonly OcrEngine $ocr) {}

    /** @throws ImportException */
    public function extract(string $absolutePath, string $mime): ExtractedText
    {
        if ($mime === 'application/pdf') {
            $text = $this->pdfText($absolutePath);
            if (mb_strlen(trim($text)) >= config('imports.min_text_chars')) {
                return new ExtractedText($this->normalize($text), 'pdf_text');
            }

            return $this->ocrPdf($absolutePath);
        }

        return $this->ocrImage($absolutePath);
    }

    private function pdfText(string $path): string
    {
        try {
            return (new PdfParser)->parseFile($path)->getText();
        } catch (Throwable $e) {
            report($e);
            throw new ImportException('Il PDF non si apre: potrebbe essere danneggiato o protetto da password.');
        }
    }

    private function ocrImage(string $path): ExtractedText
    {
        if (! $this->ocr->available()) {
            throw new ImportException('È una foto o una scansione: premi «Leggi la scansione» per leggerla sul tuo dispositivo, oppure inserisci i dati a mano guardando il documento.');
        }

        return $this->checked($this->ocr->recognize($path));
    }

    private function ocrPdf(string $path): ExtractedText
    {
        if (! $this->ocr->available()) {
            throw new ImportException('Il PDF è una scansione senza testo: premi «Leggi la scansione» per leggerla sul tuo dispositivo, oppure inserisci i dati a mano guardando il documento.');
        }
        $dir = sys_get_temp_dir().'/import-'.bin2hex(random_bytes(6));
        mkdir($dir);
        try {
            $r = Process::timeout(60)->run(['pdftoppm', '-r', '300', '-png', '-l', '5', $path, $dir.'/p']);
            if (! $r->successful()) {
                throw new ImportException('La scansione PDF non si converte in immagini sul server: inserisci i dati a mano.');
            }
            $pages = glob($dir.'/p*.png') ?: [];
            sort($pages);
            $text = implode("\n", array_map(fn ($p) => $this->ocr->recognize($p), $pages));
        } finally {
            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }

        return $this->checked($text);
    }

    private function checked(string $text): ExtractedText
    {
        if (mb_strlen(trim($text)) < config('imports.min_text_chars')) {
            throw new ImportException('Il testo della scansione non è leggibile: inserisci i dati a mano.');
        }

        return new ExtractedText($this->normalize($text), 'ocr', ['Testo ottenuto da scansione: controlla con attenzione ogni valore.']);
    }

    private function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\t", "\u{00A0}"], ["\n", "\n", ' ', ' '], $text);

        return trim(preg_replace('/[ ]{2,}/', ' ', $text) ?? $text);
    }
}
