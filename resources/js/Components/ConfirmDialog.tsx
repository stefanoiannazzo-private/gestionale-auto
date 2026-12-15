import { useEffect, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { Button } from './ui';

/**
 * Finestra di conferma per le azioni che non si possono annullare (es. cancellazioni).
 * Il fuoco parte da «Annulla», così un Invio involontario non conferma; Esc o un clic fuori chiudono.
 */
export default function ConfirmDialog({
    open,
    title,
    children,
    confirmLabel,
    processing,
    onConfirm,
    onClose,
}: {
    open: boolean;
    title: string;
    children: ReactNode;
    confirmLabel: string;
    processing?: boolean;
    onConfirm: () => void;
    onClose: () => void;
}) {
    const cancelRef = useRef<HTMLButtonElement>(null);

    useEffect(() => {
        if (!open) return;
        cancelRef.current?.focus();
        const onKey = (e: KeyboardEvent) => e.key === 'Escape' && !processing && onClose();
        const overflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        document.addEventListener('keydown', onKey);
        return () => {
            document.body.style.overflow = overflow;
            document.removeEventListener('keydown', onKey);
        };
    }, [open, onClose, processing]);

    if (!open) return null;

    return createPortal(
        <div className="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center" role="alertdialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-body">
            <div className="absolute inset-0 bg-neutral-900/50" onClick={() => !processing && onClose()} aria-hidden="true" />
            <div className="relative w-full max-w-md rounded-lg bg-white shadow-2xl">
                <div className="flex gap-4 px-6 pt-6">
                    <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-700" aria-hidden="true">
                        <TrashIcon className="h-5 w-5" />
                    </span>
                    <div className="min-w-0">
                        <h2 id="confirm-title" className="text-lg font-semibold">
                            {title}
                        </h2>
                        <div id="confirm-body" className="mt-2 space-y-2 text-sm text-neutral-700">
                            {children}
                        </div>
                    </div>
                </div>
                <div className="mt-6 flex flex-col-reverse gap-2 rounded-b-lg border-t border-neutral-200 bg-neutral-50 px-6 py-4 sm:flex-row sm:justify-end sm:gap-3">
                    <button
                        ref={cancelRef}
                        type="button"
                        onClick={onClose}
                        disabled={processing}
                        className="inline-flex items-center justify-center rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold text-neutral-800 transition hover:bg-neutral-100 disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        Annulla
                    </button>
                    <Button type="button" variant="danger" onClick={onConfirm} disabled={processing}>
                        {processing ? 'Cancellazione…' : confirmLabel}
                    </Button>
                </div>
            </div>
        </div>,
        document.body,
    );
}

export function TrashIcon({ className }: { className?: string }) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round" className={className} aria-hidden="true">
            <path d="M4 7h16" />
            <path d="M10 11v6M14 11v6" />
            <path d="M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12" />
            <path d="M9 7V4.5A1.5 1.5 0 0 1 10.5 3h3A1.5 1.5 0 0 1 15 4.5V7" />
        </svg>
    );
}
