import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { copyFileSync, mkdirSync } from 'node:fs';
import { defineConfig, type Plugin } from 'vite';

/*
 * Lettura delle scansioni nel browser (Importa documento): motore OCR e lingua italiana serviti dal
 * gestionale stesso in public/build/ocr, senza CDN esterni. Il documento non lascia il dispositivo.
 */
function ocrAssets(): Plugin {
    const files: Array<[string, string]> = [
        ['node_modules/tesseract.js/dist/worker.min.js', 'worker.min.js'],
        ['node_modules/tesseract.js-core/tesseract-core-lstm.wasm.js', 'tesseract-core-lstm.wasm.js'],
        ['node_modules/tesseract.js-core/tesseract-core-simd-lstm.wasm.js', 'tesseract-core-simd-lstm.wasm.js'],
        ['node_modules/tesseract.js-core/tesseract-core-relaxedsimd-lstm.wasm.js', 'tesseract-core-relaxedsimd-lstm.wasm.js'],
        ['node_modules/@tesseract.js-data/ita/4.0.0_best_int/ita.traineddata.gz', 'ita.traineddata.gz'],
    ];
    return {
        name: 'ocr-assets',
        apply: 'build',
        closeBundle() {
            mkdirSync('public/build/ocr', { recursive: true });
            for (const [from, to] of files) copyFileSync(from, `public/build/ocr/${to}`);
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx', 'resources/css/site.css', 'resources/js/site.ts'],
            refresh: true,
        }),
        react(),
        tailwindcss(),
        ocrAssets(),
    ],
});
