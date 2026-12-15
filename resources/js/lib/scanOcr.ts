/*
 * Lettura di una scansione nel browser (OCR con Tesseract, lingua italiana). Il file si legge
 * dal gestionale e resta sul dispositivo: al server si manda solo il testo ricavato.
 * Le librerie si caricano solo quando servono.
 */
type Progress = (message: string, ratio: number) => void;

const OCR_BASE = '/build/ocr';

async function pdfPages(data: ArrayBuffer, onProgress: Progress): Promise<HTMLCanvasElement[]> {
    const pdfjs = await import('pdfjs-dist');
    // Worker come file .js (non .mjs): l'hosting lo serve con il tipo giusto.
    pdfjs.GlobalWorkerOptions.workerPort ??= new Worker(new URL('pdfjs-dist/build/pdf.worker.min.mjs', import.meta.url), { type: 'module' });
    const doc = await pdfjs.getDocument({ data }).promise;
    const pages: HTMLCanvasElement[] = [];
    const count = Math.min(doc.numPages, 3); // il contratto sta in una pagina; le altre sono condizioni
    for (let i = 1; i <= count; i++) {
        onProgress(`Preparo la pagina ${i} di ${count}…`, 0.05);
        const page = await doc.getPage(i);
        const viewport = page.getViewport({ scale: 300 / 72 }); // circa 300 dpi
        const canvas = document.createElement('canvas');
        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);
        await page.render({ canvas, viewport }).promise;
        pages.push(canvas);
    }
    await doc.cleanup();
    return pages;
}

export async function readScan(fileUrl: string, mime: string, onProgress: Progress): Promise<string> {
    onProgress('Scarico il documento…', 0);
    const res = await fetch(fileUrl, { credentials: 'same-origin' });
    if (!res.ok) throw new Error('Il documento non si apre.');
    const blob = await res.blob();
    const images: Array<HTMLCanvasElement | Blob> = mime === 'application/pdf' ? await pdfPages(await blob.arrayBuffer(), onProgress) : [blob];

    onProgress('Carico il motore di lettura (la prima volta può volerci qualche secondo)…', 0.1);
    const { createWorker, PSM } = await import('tesseract.js');
    const origin = window.location.origin;
    const worker = await createWorker('ita', 1, {
        workerPath: `${origin}${OCR_BASE}/worker.min.js`,
        corePath: `${origin}${OCR_BASE}/`,
        langPath: `${origin}${OCR_BASE}`,
        workerBlobURL: false,
    });
    try {
        const texts: string[] = [];
        // Due letture per pagina: automatica (righe) e a blocco unico (tiene insieme le colonne degli importi).
        const modes = [PSM.AUTO, PSM.SINGLE_BLOCK];
        const total = images.length * modes.length;
        let done = 0;
        for (const img of images) {
            for (const mode of modes) {
                onProgress(`Leggo la scansione (${done + 1} di ${total})…`, 0.15 + (0.85 * done) / total);
                await worker.setParameters({ tessedit_pageseg_mode: mode });
                const { data } = await worker.recognize(img);
                texts.push(data.text);
                done++;
            }
        }
        onProgress('Fatto.', 1);
        return texts.join('\n');
    } finally {
        await worker.terminate();
    }
}
