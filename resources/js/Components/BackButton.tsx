import { router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';

/**
 * Pulsante «Torna indietro» delle schede (veicolo, cliente, fornitore, pratica, lavorazione…).
 *
 * Riporta alla pagina da cui si è arrivati, saltando i moduli già compilati (dopo un «Salva»
 * non si torna al modulo) e conservando i filtri dell'elenco. Se la scheda è stata aperta
 * direttamente (link, ricarica senza percorso), torna alla pagina «madre»: per esempio da
 * /veicoli/12/modifica a /veicoli/12, da /veicoli/12 a /veicoli.
 */

const KEY = 'gestionale.percorso';
const MAX = 50;

const FORM = /\/(nuovo|nuova|modifica|create|stato-uso)$/;

function pathOf(url: string): string {
    return url.split('?')[0].split('#')[0].replace(/\/+$/, '') || '/';
}

function currentUrl(): string {
    return window.location.pathname + window.location.search;
}

function load(): string[] {
    try {
        const raw = sessionStorage.getItem(KEY);
        const list = raw ? JSON.parse(raw) : [];
        return Array.isArray(list) ? list.filter((u) => typeof u === 'string') : [];
    } catch {
        return [];
    }
}

function save(trail: string[]): void {
    try {
        sessionStorage.setItem(KEY, JSON.stringify(trail.slice(-MAX)));
    } catch {
        // spazio esaurito o navigazione privata: si usa la pagina madre
    }
}

function record(url: string): void {
    const trail = load();
    const last = trail[trail.length - 1];
    if (last !== undefined && pathOf(last) === pathOf(url)) {
        trail[trail.length - 1] = url; // stessa pagina (filtri, errori di validazione): aggiorna
    } else if (trail.length >= 2 && trail[trail.length - 2] === url) {
        trail.pop(); // tasto indietro del browser
    } else {
        trail.push(url);
    }
    save(trail);
}

let listening = false;

function listen(): void {
    if (listening || typeof window === 'undefined') return;
    listening = true;
    record(currentUrl());
    router.on('navigate', (event) => record(event.detail.page.url));
}

/** Pagina madre: /sezione/id per le sottopagine di una scheda, altrimenti /sezione. */
export function parentPath(path: string, base: string): string | null {
    const rest = pathOf(path).slice(base.length).split('/').filter(Boolean);
    if (rest.length < 2) return null;
    const keep = rest.length > 2 ? 2 : 1;
    return `${base}/${rest.slice(0, keep).join('/')}`;
}

export function BackButton({ base }: { base: string }) {
    const url = usePage().url;
    useEffect(listen, []);

    const root = base.replace(/\/+$/, '');
    const here = pathOf(url);
    const fallback = parentPath(here, root);
    if (!fallback) return null;

    const goBack = () => {
        const trail = load();
        for (let i = trail.length - 2; i >= 0; i--) {
            const p = pathOf(trail[i]);
            if (p === here || FORM.test(p)) continue;
            if (!p.startsWith(root || '/')) continue;
            save(trail.slice(0, i));
            router.visit(trail[i]);
            return;
        }
        router.visit(fallback);
    };

    return (
        <button
            type="button"
            onClick={goBack}
            className="inline-flex items-center gap-2 rounded-md border border-neutral-300 bg-white px-3 py-2 text-sm font-semibold text-neutral-800 shadow-sm hover:bg-neutral-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700"
        >
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                <path d="M19 12H5" />
                <path d="m12 19-7-7 7-7" />
            </svg>
            Torna indietro
        </button>
    );
}
