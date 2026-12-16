<?php

use App\Services\Imports\Parsers\Auto1ContractParser;
use App\Services\Imports\Parsers\GenericIdentifiersParser;
use App\Services\Imports\Parsers\Invoices\FibeRicambiInvoiceParser;

/*
 * Importazione documenti di acquisto (Fase 7).
 *
 * Nessun provider esterno: il testo dei PDF si legge in locale (smalot/pdfparser).
 * L'OCR delle scansioni è un adattatore configurabile: «none» (predefinito) oppure
 * «tesseract», binario installato sul server, senza invio del documento a terzi.
 */
return [
    'ocr' => [
        'driver' => env('IMPORT_OCR_DRIVER', 'none'), // none | tesseract
        'tesseract_binary' => env('IMPORT_TESSERACT_BINARY', 'tesseract'),
        'languages' => env('IMPORT_TESSERACT_LANG', 'ita'),
        'timeout_seconds' => (int) env('IMPORT_OCR_TIMEOUT', 60),
    ],
    // Sotto questa lunghezza il testo di un PDF si considera assente (scansione senza testo).
    'min_text_chars' => 20,
    'max_kb' => (int) env('IMPORT_MAX_KB', 20480),
    'mimes' => ['application/pdf', 'image/jpeg', 'image/png'],
    // Parser in ordine di priorità: il primo che riconosce il documento lo interpreta.
    // Il contratto AUTO1 è il documento d'acquisto reale del rivenditore (F7.4); il generico resta per gli altri.
    'parsers' => [
        Auto1ContractParser::class,
        GenericIdentifiersParser::class,
    ],
    // Layout per sezione, scelti nella tendina prima di caricare il file. Per un nuovo fornitore
    // basta un parser che implementa SupplierInvoiceParser e una voce qui sotto.
    'layouts' => [
        'vehicle_contract' => [
            'auto1' => ['label' => 'Contratto AUTO1', 'parser' => Auto1ContractParser::class],
            'generic' => ['label' => 'Altro documento (solo telaio, targa, km e immatricolazione)', 'parser' => GenericIdentifiersParser::class],
        ],
        'supplier_invoice' => [
            'fibe_ricambi' => ['label' => 'FI.BE. Ricambi (fattura con le targhe)', 'parser' => FibeRicambiInvoiceParser::class],
        ],
    ],
];
