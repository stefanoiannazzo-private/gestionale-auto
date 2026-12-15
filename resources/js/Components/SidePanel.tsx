import { useEffect, type FormEvent, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { Button } from './ui';

/**
 * Pannello che scorre da destra sopra la pagina, con i pulsanti fissi in basso.
 * Ha un proprio modulo: l'invio non raggiunge il modulo della pagina sottostante.
 */
export default function SidePanel({
    title,
    open,
    onClose,
    onSubmit,
    submitLabel,
    processing,
    children,
}: {
    title: string;
    open: boolean;
    onClose: () => void;
    onSubmit: () => void;
    submitLabel: string;
    processing?: boolean;
    children: ReactNode;
}) {
    useEffect(() => {
        if (!open) return;
        const onKey = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
        const overflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        document.addEventListener('keydown', onKey);
        return () => {
            document.body.style.overflow = overflow;
            document.removeEventListener('keydown', onKey);
        };
    }, [open, onClose]);

    if (!open) return null;

    function submit(e: FormEvent) {
        e.preventDefault();
        // Il portale porta comunque l'evento React al modulo della pagina: lo fermiamo qui.
        e.stopPropagation();
        onSubmit();
    }

    return createPortal(
        <div className="fixed inset-0 z-50 flex justify-end" role="dialog" aria-modal="true" aria-labelledby="side-panel-title">
            <style>{PANEL_CSS}</style>
            <div className="side-panel-backdrop absolute inset-0 bg-neutral-900/40" onClick={onClose} aria-hidden="true" />
            <form onSubmit={submit} noValidate className="side-panel relative flex h-full w-full max-w-2xl flex-col bg-white shadow-2xl">
                <header className="flex items-center justify-between border-b border-neutral-200 px-6 py-4">
                    <h2 id="side-panel-title" className="text-lg font-semibold">
                        {title}
                    </h2>
                    <button type="button" onClick={onClose} aria-label="Chiudi" className="flex h-9 w-9 items-center justify-center rounded-md text-2xl leading-none text-neutral-500 hover:bg-neutral-100 hover:text-neutral-900">
                        ×
                    </button>
                </header>
                <div className="flex-1 space-y-5 overflow-y-auto px-6 py-5">{children}</div>
                <footer className="flex justify-end gap-3 border-t border-neutral-200 bg-neutral-50 px-6 py-4">
                    <Button type="button" variant="secondary" onClick={onClose}>
                        Annulla
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {processing ? 'Salvataggio…' : submitLabel}
                    </Button>
                </footer>
            </form>
        </div>,
        document.body,
    );
}

const PANEL_CSS = `
@keyframes side-panel-in { from { transform: translateX(100%); } to { transform: translateX(0); } }
@keyframes side-panel-fade { from { opacity: 0; } to { opacity: 1; } }
.side-panel { animation: side-panel-in .22s ease-out; }
.side-panel-backdrop { animation: side-panel-fade .2s ease-out; }
@media (prefers-reduced-motion: reduce) { .side-panel, .side-panel-backdrop { animation: none; } }
`;

/** Errori di validazione come { campo: primo messaggio }. */
export type FieldErrors = Record<string, string | undefined>;

/**
 * Invia un modulo in JSON al gestionale (stesse regole del modulo completo).
 * Restituisce i dati creati oppure gli errori dei campi.
 */
export async function postJson<T>(url: string, data: unknown): Promise<{ ok: true; data: T } | { ok: false; errors: FieldErrors }> {
    const xsrf = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
    try {
        const res = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf },
            body: JSON.stringify(data),
        });
        if (res.ok) return { ok: true, data: (await res.json()) as T };
        if (res.status === 422) {
            const body = (await res.json()) as { errors?: Record<string, string[]> };
            return { ok: false, errors: Object.fromEntries(Object.entries(body.errors ?? {}).map(([k, v]) => [k, v[0]])) };
        }
        if (res.status === 403) return { ok: false, errors: { _form: 'Non hai il permesso per questa operazione.' } };
        if (res.status === 419) return { ok: false, errors: { _form: 'La sessione è scaduta: ricarica la pagina e riprova.' } };
        return { ok: false, errors: { _form: 'Salvataggio non riuscito. Riprova tra poco.' } };
    } catch {
        return { ok: false, errors: { _form: 'Connessione assente: controlla la rete e riprova.' } };
    }
}

export function FormError({ message }: { message?: string }) {
    if (!message) return null;
    return (
        <p role="alert" className="rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900">
            {message}
        </p>
    );
}
