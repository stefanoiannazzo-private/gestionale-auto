import { useEffect, useRef, useState } from 'react';

type LightboxPhoto = { id: number; large: string; medium: string };

/** Galleria a schermo intero: frecce, tastiera e scorrimento col dito. */
export function Lightbox({ photos, index, onClose, title }: { photos: LightboxPhoto[]; index: number; onClose: () => void; title?: string }) {
    const [i, setI] = useState(index);
    const touch = useRef<number | null>(null);
    const count = photos.length;
    const go = (d: number) => setI((n) => (n + d + count) % count);

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') onClose();
            if (e.key === 'ArrowRight') go(1);
            if (e.key === 'ArrowLeft') go(-1);
        };
        window.addEventListener('keydown', onKey);
        const overflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            window.removeEventListener('keydown', onKey);
            document.body.style.overflow = overflow;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // Precarica le foto vicine per uno scorrimento immediato.
    useEffect(() => {
        [1, -1].forEach((d) => {
            const p = photos[(i + d + count) % count];
            if (p) new Image().src = p.large;
        });
    }, [i, photos, count]);

    const photo = photos[i];
    if (!photo) return null;

    return (
        <div
            className="fixed inset-0 z-[60] flex flex-col bg-black text-white"
            role="dialog"
            aria-modal="true"
            aria-label={title ? `Foto di ${title}` : 'Foto'}
            onTouchStart={(e) => (touch.current = e.touches[0]?.clientX ?? null)}
            onTouchEnd={(e) => {
                if (touch.current === null) return;
                const dx = (e.changedTouches[0]?.clientX ?? touch.current) - touch.current;
                touch.current = null;
                if (Math.abs(dx) > 50) go(dx < 0 ? 1 : -1);
            }}
        >
            <div className="flex items-center justify-between gap-3 px-4 py-3" style={{ paddingTop: 'max(0.75rem, env(safe-area-inset-top))' }}>
                <span className="text-sm tabular-nums text-white/80">
                    {i + 1} / {count}
                </span>
                {title && <span className="truncate text-sm font-medium">{title}</span>}
                <button type="button" onClick={onClose} aria-label="Chiudi galleria" className="flex h-10 w-10 items-center justify-center rounded-full bg-white/10 hover:bg-white/20" autoFocus>
                    <svg viewBox="0 0 24 24" className="h-6 w-6" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" aria-hidden="true">
                        <path d="M6 6l12 12M18 6 6 18" />
                    </svg>
                </button>
            </div>
            <div className="relative flex min-h-0 flex-1 items-center justify-center px-2" onClick={(e) => e.target === e.currentTarget && onClose()}>
                <img key={photo.id} src={photo.large} alt={`Foto ${i + 1} di ${count}`} className="max-h-full max-w-full select-none object-contain" draggable={false} />
                {count > 1 && (
                    <>
                        <button
                            type="button"
                            onClick={() => go(-1)}
                            aria-label="Foto precedente"
                            className="absolute left-2 top-1/2 flex h-12 w-12 -translate-y-1/2 items-center justify-center rounded-full bg-black/40 hover:bg-black/60 sm:left-4"
                        >
                            <svg viewBox="0 0 24 24" className="h-6 w-6" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                <path d="m15 5-7 7 7 7" />
                            </svg>
                        </button>
                        <button
                            type="button"
                            onClick={() => go(1)}
                            aria-label="Foto successiva"
                            className="absolute right-2 top-1/2 flex h-12 w-12 -translate-y-1/2 items-center justify-center rounded-full bg-black/40 hover:bg-black/60 sm:right-4"
                        >
                            <svg viewBox="0 0 24 24" className="h-6 w-6" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                <path d="m9 5 7 7-7 7" />
                            </svg>
                        </button>
                    </>
                )}
            </div>
            {count > 1 && (
                <div className="flex gap-2 overflow-x-auto px-4 py-3" style={{ paddingBottom: 'max(0.75rem, env(safe-area-inset-bottom))' }}>
                    {photos.map((p, n) => (
                        <button
                            key={p.id}
                            type="button"
                            onClick={() => setI(n)}
                            aria-label={`Vai alla foto ${n + 1}`}
                            aria-current={n === i ? 'true' : undefined}
                            className={`shrink-0 overflow-hidden rounded-md border-2 ${n === i ? 'border-white' : 'border-transparent opacity-60'}`}
                        >
                            <img src={p.medium} alt="" className="h-14 w-20 object-cover" loading="lazy" />
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}

/** Aeroplanino di carta (condividi). */
export function SendIcon({ className = 'h-5 w-5' }: { className?: string }) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.9} strokeLinecap="round" strokeLinejoin="round" className={className} aria-hidden="true">
            <path d="M21.5 2.5 10.5 13.5" />
            <path d="M21.5 2.5 14.5 21.5l-4-8-8-4Z" />
        </svg>
    );
}

/** Finestra di condivisione del link pubblico: copia link e WhatsApp. */
export function ShareDialog({ url, title, price, onClose }: { url: string | null; title: string; price: string | null; onClose: () => void }) {
    const [copied, setCopied] = useState(false);
    const text = [title, price].filter(Boolean).join(' · ');

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [onClose]);

    async function copy() {
        if (!url) return;
        try {
            await navigator.clipboard.writeText(url);
        } catch {
            const t = document.createElement('textarea');
            t.value = url;
            document.body.appendChild(t);
            t.select();
            document.execCommand('copy');
            t.remove();
        }
        setCopied(true);
        window.setTimeout(() => setCopied(false), 2500);
    }

    return (
        <div className="fixed inset-0 z-[60] flex items-end justify-center sm:items-center" role="dialog" aria-modal="true" aria-labelledby="share-title">
            <button type="button" aria-label="Chiudi" className="absolute inset-0 bg-black/40" onClick={onClose} />
            <div className="relative w-full max-w-md rounded-t-3xl bg-white px-5 pb-8 pt-3 shadow-2xl sm:rounded-2xl sm:pt-5" style={{ paddingBottom: 'max(2rem, env(safe-area-inset-bottom))' }}>
                <div className="mx-auto mb-4 h-1.5 w-10 rounded-full bg-neutral-300 sm:hidden" aria-hidden="true" />
                <div className="mb-4 flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <h2 id="share-title" className="flex items-center gap-2 text-lg font-bold">
                            <SendIcon /> Condividi il veicolo
                        </h2>
                        <p className="truncate text-sm text-neutral-600">{text}</p>
                    </div>
                    <button type="button" onClick={onClose} aria-label="Chiudi" className="rounded-full p-2 text-neutral-500 hover:bg-neutral-100">
                        <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" aria-hidden="true">
                            <path d="M6 6l12 12M18 6 6 18" />
                        </svg>
                    </button>
                </div>

                {url ? (
                    <>
                        <div className="mb-4 rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm break-all text-neutral-700">{url}</div>
                        <div className="grid gap-3">
                            <button
                                type="button"
                                onClick={copy}
                                className="flex items-center justify-center gap-2 rounded-xl border border-neutral-300 bg-white px-4 py-3 font-semibold text-neutral-800 hover:bg-neutral-50"
                            >
                                <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth={1.9} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                    <rect x="8" y="8" width="13" height="13" rx="2" />
                                    <path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3" />
                                </svg>
                                {copied ? 'Link copiato!' : 'Copia link'}
                            </button>
                            <a
                                href={`https://wa.me/?text=${encodeURIComponent(`${text}\n${url}`)}`}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="flex items-center justify-center gap-2 rounded-xl bg-[#25D366] px-4 py-3 font-semibold text-[#073b1c] hover:bg-[#1ebe5b]"
                            >
                                <SendIcon />
                                Condividi su WhatsApp
                            </a>
                        </div>
                        <p className="sr-only" aria-live="polite">
                            {copied ? 'Link copiato negli appunti' : ''}
                        </p>
                    </>
                ) : (
                    <p className="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        Questo veicolo non è visibile sul sito, quindi non ha ancora un link pubblico. Segna il veicolo come pronto e pubblicalo sul sito dalla sezione Canali per poterlo condividere.
                    </p>
                )}
            </div>
        </div>
    );
}

const MAX_SIDE = 2560;

/**
 * Prepara una foto del telefono per il caricamento: ridimensiona a 2560 px sul lato lungo e la
 * converte in JPEG (anche le HEIC dell'iPhone). Se il browser non riesce a leggerla, invia l'originale.
 */
export async function preparePhoto(file: File): Promise<File> {
    const small = file.size < 2.5 * 1024 * 1024 && /image\/(jpeg|png|webp)/.test(file.type);
    if (small) return file;
    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
        const w = Math.round(bitmap.width * scale);
        const h = Math.round(bitmap.height * scale);
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        canvas.getContext('2d')?.drawImage(bitmap, 0, 0, w, h);
        bitmap.close();
        const blob = await new Promise<Blob | null>((r) => canvas.toBlob(r, 'image/jpeg', 0.88));
        if (!blob) return file;
        const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';
        return new File([blob], name, { type: 'image/jpeg', lastModified: file.lastModified });
    } catch {
        return file;
    }
}
