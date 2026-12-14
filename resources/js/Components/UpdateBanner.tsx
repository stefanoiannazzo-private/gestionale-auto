import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { cx } from './ui';

const EVERY_MS = 60 * 1000;
/** Due controlli ravvicinati (es. focus + visibilità) contano come uno. */
const MIN_GAP_MS = 15 * 1000;
/** «Più tardi»: l'avviso ricompare dopo questo tempo, finché non si aggiorna. */
const SNOOZE_MS = 10 * 60 * 1000;

/**
 * Avviso di nuova versione, sul modello di Ricetta Quadra: confronta la versione degli asset caricata
 * con quella pubblicata appena si apre la pagina, ogni minuto, quando si torna sulla scheda o nell'app,
 * quando torna la rete e quando la pagina viene ripresa dalla memoria (app installata su iPhone e Android).
 * A ogni controllo chiede anche al service worker di aggiornarsi. «Aggiorna ora» ricarica la pagina.
 */
export function UpdateBanner({ url, offsetTop = false }: { url: string; offsetTop?: boolean }) {
    const loaded = usePage().version;
    const [available, setAvailable] = useState<string | null>(null);
    const [snoozedUntil, setSnoozedUntil] = useState(0);
    const [, tick] = useState(0);

    useEffect(() => {
        if (!loaded) return;
        let stopped = false;
        let busy = false;
        let last = 0;
        const check = async () => {
            if (stopped || busy || document.visibilityState !== 'visible' || Date.now() - last < MIN_GAP_MS) return;
            busy = true;
            last = Date.now();
            try {
                const res = await fetch(`${url}?t=${Date.now()}`, {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                    credentials: 'same-origin',
                });
                if (res.ok) {
                    const data = (await res.json()) as { version: string | null };
                    if (data.version && data.version !== loaded) setAvailable(data.version);
                }
                // anche il service worker dell'app installata si aggiorna, se è cambiato
                void navigator.serviceWorker
                    ?.getRegistration()
                    .then((reg) => reg?.update())
                    .catch(() => undefined);
            } catch {
                // rete assente: si riprova al prossimo giro
            } finally {
                busy = false;
            }
        };
        const onEvent = () => void check();
        const timer = window.setInterval(() => {
            tick((n) => n + 1); // fa ricomparire l'avviso alla fine del «Più tardi»
            void check();
        }, EVERY_MS);
        document.addEventListener('visibilitychange', onEvent);
        window.addEventListener('focus', onEvent);
        window.addEventListener('online', onEvent);
        window.addEventListener('pageshow', onEvent);
        void check();
        return () => {
            stopped = true;
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', onEvent);
            window.removeEventListener('focus', onEvent);
            window.removeEventListener('online', onEvent);
            window.removeEventListener('pageshow', onEvent);
        };
    }, [loaded, url]);

    if (!available || snoozedUntil > Date.now()) return null;

    return (
        <div
            role="alertdialog"
            aria-labelledby="aggiornamento-titolo"
            className={cx(
                'fixed inset-x-0 z-[60] mx-auto w-[min(34rem,calc(100%-1.25rem))] animate-[scendi_.35s_ease-out] overflow-hidden rounded-2xl bg-brand-700 text-white shadow-2xl shadow-neutral-900/30',
                offsetTop ? 'top-[calc(3.5rem+env(safe-area-inset-top))]' : 'top-[calc(0.75rem+env(safe-area-inset-top))]',
            )}
        >
            <div className="flex items-start gap-3 px-4 pb-3 pt-4">
                <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white/15" aria-hidden="true">
                    <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth={2.2} strokeLinecap="round" strokeLinejoin="round">
                        <path d="M20 11a8 8 0 1 0-2.3 5.7" />
                        <path d="M20 4v7h-7" />
                    </svg>
                </span>
                <div className="min-w-0">
                    <p id="aggiornamento-titolo" className="font-bold leading-tight">
                        Ci sono nuovi aggiornamenti del gestionale
                    </p>
                    <p className="mt-1 text-sm leading-snug text-white/85">Premi «Aggiorna ora» per usare la versione nuova. Se stai compilando qualcosa, salva prima.</p>
                </div>
            </div>
            <div className="flex items-center justify-end gap-2 bg-black/10 px-4 py-2.5">
                <button type="button" onClick={() => setSnoozedUntil(Date.now() + SNOOZE_MS)} className="rounded-md px-3 py-2 text-sm font-medium text-white/85 hover:bg-white/10 hover:text-white">
                    Più tardi
                </button>
                <button
                    type="button"
                    onClick={() => window.location.reload()}
                    className="rounded-lg bg-white px-5 py-2 text-sm font-bold uppercase tracking-wide text-brand-800 shadow hover:bg-neutral-100"
                >
                    Aggiorna ora
                </button>
            </div>
        </div>
    );
}
