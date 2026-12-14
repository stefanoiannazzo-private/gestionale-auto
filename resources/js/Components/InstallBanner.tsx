import { useEffect, useState, type ReactNode } from 'react';
import { cx } from './ui';

/**
 * Invito a installare il gestionale come app, sempre visibile finché l'app non è installata.
 * - Android e Chrome/Edge su computer: pulsante «Installa app» che apre l'invito del browser
 *   (evento `beforeinstallprompt`, catturato in app.blade.php prima che React parta).
 * - iPhone/iPad: istruzioni illustrate (••• › Condividi › Aggiungi alla schermata Home).
 * - Safari su Mac: Archivio › Aggiungi al Dock.
 * - Se il browser non offre l'invito: istruzioni dal menu del browser.
 * Non compare quando il gestionale è già aperto come app. «Non ora» lo nasconde per qualche giorno;
 * dal menu «Installa l'app» lo si riapre quando si vuole.
 */

const SNOOZE_KEY = 'gestionale.install.snoozed';
const SNOOZE_DAYS = 3;
/** Quanto aspettare l'invito del browser prima di mostrare le istruzioni manuali. */
const PROMPT_WAIT_MS = 2500;
export const OPEN_INSTALL_EVENT = 'install-banner-open';

type PromptEvent = Event & { prompt: () => Promise<void>; userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }> };
type Win = Window & { __installPrompt?: PromptEvent | null; __appInstalled?: boolean };
type Mode = 'prompt' | 'ios' | 'mac-safari' | 'android-menu' | 'desktop-menu' | 'unsupported';

const win = () => window as Win;

export function isStandalone(): boolean {
    if (typeof window === 'undefined') return false;
    return (
        window.matchMedia('(display-mode: standalone)').matches ||
        window.matchMedia('(display-mode: fullscreen)').matches ||
        window.matchMedia('(display-mode: minimal-ui)').matches ||
        (navigator as Navigator & { standalone?: boolean }).standalone === true
    );
}

function detect(): Exclude<Mode, 'prompt'> {
    const ua = navigator.userAgent;
    const ios = /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
    if (ios) return 'ios';
    const chromium = /Chrome|Chromium|CriOS|Edg\/|SamsungBrowser|OPR\//.test(ua);
    if (/Macintosh/.test(ua) && /Safari/.test(ua) && !chromium && !/Firefox/.test(ua)) return 'mac-safari';
    if (/Android/.test(ua)) return 'android-menu';
    if (chromium) return 'desktop-menu';
    return 'unsupported';
}

function snoozed(): boolean {
    try {
        const until = Number(localStorage.getItem(SNOOZE_KEY) ?? 0);
        return until > Date.now();
    } catch {
        return false;
    }
}

function snooze() {
    try {
        localStorage.setItem(SNOOZE_KEY, String(Date.now() + SNOOZE_DAYS * 24 * 60 * 60 * 1000));
    } catch {
        // archiviazione non disponibile (navigazione privata): resta solo chiuso per questa pagina
    }
}

/** Apre l'invito anche se era stato chiuso con «Non ora» (dal menu). */
export function openInstallBanner() {
    try {
        localStorage.removeItem(SNOOZE_KEY);
    } catch {
        // niente
    }
    window.dispatchEvent(new Event(OPEN_INSTALL_EVENT));
}

/** Vero quando ha senso offrire «Installa l'app» nel menu (cioè non si è già dentro l'app). */
export function useCanInstall(): boolean {
    const [can, setCan] = useState(false);
    useEffect(() => setCan(!isStandalone() && !win().__appInstalled), []);
    return can;
}

export function InstallBanner({ variant = 'app' }: { variant?: 'app' | 'login' }) {
    const [mode, setMode] = useState<Mode | null>(null);
    const [open, setOpen] = useState(false);
    const [done, setDone] = useState(false);

    useEffect(() => {
        if (isStandalone() || win().__appInstalled) return;
        const fallback = detect();
        const pick = () => setMode(win().__installPrompt ? 'prompt' : fallback);
        let timer: number | undefined;
        if (win().__installPrompt || fallback === 'ios' || fallback === 'mac-safari') {
            pick();
        } else {
            // Chrome ed Edge mandano l'invito poco dopo il caricamento: lo aspettiamo un attimo.
            timer = window.setTimeout(pick, PROMPT_WAIT_MS);
        }
        const onReady = () => {
            window.clearTimeout(timer);
            setMode('prompt');
        };
        const onInstalled = () => {
            setOpen(false);
            setDone(true);
            window.setTimeout(() => setDone(false), 6000);
        };
        const onOpen = () => {
            pick();
            setOpen(true);
        };
        if (!snoozed()) setOpen(true);
        window.addEventListener('install-prompt-ready', onReady);
        window.addEventListener('install-done', onInstalled);
        window.addEventListener(OPEN_INSTALL_EVENT, onOpen);
        return () => {
            window.clearTimeout(timer);
            window.removeEventListener('install-prompt-ready', onReady);
            window.removeEventListener('install-done', onInstalled);
            window.removeEventListener(OPEN_INSTALL_EVENT, onOpen);
        };
    }, []);

    const install = async () => {
        const e = win().__installPrompt;
        if (!e) {
            setMode(detect());
            return;
        }
        await e.prompt();
        const { outcome } = await e.userChoice;
        win().__installPrompt = null;
        if (outcome === 'accepted') {
            setOpen(false);
        } else {
            // L'invito del browser si può usare una sola volta: da qui in poi servono le istruzioni.
            setMode(detect());
        }
    };

    const close = () => {
        snooze();
        setOpen(false);
    };

    if (done) {
        return (
            <div role="status" className={cx(positionCls(variant), 'rounded-2xl bg-emerald-700 px-5 py-4 text-sm font-medium text-white shadow-xl')}>
                Fatto! Trovi il gestionale tra le app, con la sua icona.
            </div>
        );
    }

    if (!open || !mode || mode === 'unsupported') return null;

    return (
        <section
            aria-label="Installa l'app del gestionale"
            className={cx(positionCls(variant), 'overflow-hidden rounded-2xl border border-brand-100 bg-white', variant === 'app' ? 'shadow-2xl shadow-neutral-900/20' : 'shadow-md')}
        >
            <div className="flex items-start gap-3 bg-brand-700 px-4 py-3 text-white">
                <img src="/pwa/icon-192.png" alt="" className="h-11 w-11 shrink-0 rounded-xl bg-white shadow" />
                <div className="min-w-0 flex-1">
                    <p className="font-bold leading-tight">Installa l'app del gestionale</p>
                    <p className="mt-0.5 text-sm leading-snug text-white/85">Si apre con un tocco dall'icona, a schermo intero, come un'app normale.</p>
                </div>
                <button type="button" onClick={close} aria-label="Chiudi" className="-mr-1 -mt-1 rounded-full p-1.5 text-white/80 hover:bg-white/15 hover:text-white">
                    <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round">
                        <path d="M6 6l12 12M18 6 6 18" />
                    </svg>
                </button>
            </div>

            <div className="px-4 py-4 text-sm text-neutral-800">
                {mode === 'prompt' && (
                    <button
                        type="button"
                        onClick={install}
                        className="flex w-full items-center justify-center gap-2 rounded-xl bg-brand-700 px-4 py-3 text-base font-bold text-white shadow-md shadow-brand-700/30 hover:bg-brand-800"
                    >
                        <DownloadIcon />
                        Installa app
                    </button>
                )}

                {mode === 'ios' && (
                    <ol className="space-y-3">
                        <Step n={1} icon={<DotsIcon />}>
                            Tocca <b>•••</b> nella barra di Safari, oppure direttamente il tasto <b>Condividi</b> <ShareIcon inline />
                        </Step>
                        <Step n={2} icon={<ShareIcon />}>
                            Tocca <b>Condividi</b>
                        </Step>
                        <Step n={3} icon={<AddIcon />}>
                            Scorri e tocca <b>Aggiungi alla schermata Home</b>. Se non lo vedi, tocca <b>Altro</b>.
                        </Step>
                        <Step n={4} icon={<span className="text-sm font-bold text-[#0a7aff]">Aggiungi</span>}>
                            Tocca <b>Aggiungi</b> in alto a destra
                        </Step>
                    </ol>
                )}

                {mode === 'mac-safari' && (
                    <ol className="space-y-3">
                        <Step n={1} icon={<span className="text-sm font-semibold">Archivio</span>}>
                            Nella barra in alto apri il menu <b>Archivio</b>
                        </Step>
                        <Step n={2} icon={<AddIcon />}>
                            Scegli <b>Aggiungi al Dock</b> e poi <b>Aggiungi</b>
                        </Step>
                    </ol>
                )}

                {mode === 'android-menu' && (
                    <ol className="space-y-3">
                        <Step n={1} icon={<KebabIcon />}>
                            Tocca <b>⋮</b> in alto a destra nel browser
                        </Step>
                        <Step n={2} icon={<AddIcon />}>
                            Tocca <b>Installa app</b> oppure <b>Aggiungi a schermata Home</b>
                        </Step>
                        <Step n={3} icon={<span className="text-sm font-bold text-brand-700">Installa</span>}>
                            Conferma con <b>Installa</b>
                        </Step>
                    </ol>
                )}

                {mode === 'desktop-menu' && (
                    <ol className="space-y-3">
                        <Step n={1} icon={<DownloadIcon />}>
                            Clicca l'icona <b>Installa</b> a destra nella barra dell'indirizzo, oppure apri il menu <b>⋮</b> del browser
                        </Step>
                        <Step n={2} icon={<AddIcon />}>
                            Scegli <b>Installa</b> (in Chrome: <b>Trasmetti, salva e condividi › Installa pagina come app</b>)
                        </Step>
                    </ol>
                )}

                <div className="mt-3 flex items-center justify-between gap-3">
                    <p className="text-xs text-neutral-500">
                        {mode === 'prompt' ? 'È gratis e non occupa spazio.' : mode === 'ios' || mode === 'mac-safari' ? 'Ci vogliono pochi secondi.' : 'Già installata? Aprila dalla sua icona.'}
                    </p>
                    <button type="button" onClick={close} className="shrink-0 rounded-md px-2 py-1 text-sm font-medium text-neutral-500 hover:bg-neutral-100 hover:text-neutral-800">
                        Non ora
                    </button>
                </div>
            </div>
        </section>
    );
}

function positionCls(variant: 'app' | 'login') {
    // nella pagina di accesso sta sotto il modulo, senza coprirlo
    if (variant === 'login') return 'relative w-full';
    return cx(
        'fixed inset-x-3 z-[45] mx-auto max-w-md animate-[sali_.4s_ease-out] sm:left-auto sm:right-6 sm:mx-0 sm:w-[26rem]',
        // su telefono resta sopra la barra di navigazione in basso
        'bottom-[calc(max(0.75rem,env(safe-area-inset-bottom))+4.75rem)] lg:bottom-6',
    );
}

function Step({ n, icon, children }: { n: number; icon: ReactNode; children: ReactNode }) {
    return (
        <li className="flex items-center gap-3">
            <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand-800">{n}</span>
            <span className="flex h-11 min-w-11 shrink-0 items-center justify-center rounded-xl border border-neutral-200 bg-neutral-50 px-2 text-[#0a7aff]">{icon}</span>
            <span className="leading-snug">{children}</span>
        </li>
    );
}

const stroke = { fill: 'none', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round', strokeLinejoin: 'round' } as const;

function ShareIcon({ inline }: { inline?: boolean }) {
    return (
        <svg viewBox="0 0 24 24" className={inline ? 'inline h-4 w-4 align-[-2px] text-[#0a7aff]' : 'h-6 w-6'} {...stroke} aria-hidden="true">
            <path d="M12 3v12" />
            <path d="m8 7 4-4 4 4" />
            <path d="M8 10H6.5A1.5 1.5 0 0 0 5 11.5v8A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5v-8a1.5 1.5 0 0 0-1.5-1.5H16" />
        </svg>
    );
}

function AddIcon() {
    return (
        <svg viewBox="0 0 24 24" className="h-6 w-6 text-neutral-800" {...stroke} aria-hidden="true">
            <rect x="4" y="4" width="16" height="16" rx="3.5" />
            <path d="M12 8.5v7M8.5 12h7" />
        </svg>
    );
}

function DotsIcon() {
    return (
        <svg viewBox="0 0 24 24" className="h-6 w-6" fill="currentColor" aria-hidden="true">
            <circle cx="5.5" cy="12" r="1.8" />
            <circle cx="12" cy="12" r="1.8" />
            <circle cx="18.5" cy="12" r="1.8" />
        </svg>
    );
}

function KebabIcon() {
    return (
        <svg viewBox="0 0 24 24" className="h-6 w-6 text-neutral-800" fill="currentColor" aria-hidden="true">
            <circle cx="12" cy="5.5" r="1.8" />
            <circle cx="12" cy="12" r="1.8" />
            <circle cx="12" cy="18.5" r="1.8" />
        </svg>
    );
}

function DownloadIcon() {
    return (
        <svg viewBox="0 0 24 24" className="h-5 w-5" {...stroke} strokeWidth={2.2} aria-hidden="true">
            <path d="M12 4v11" />
            <path d="m7.5 10.5 4.5 4.5 4.5-4.5" />
            <path d="M5 19.5h14" />
        </svg>
    );
}
