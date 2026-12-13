import { usePage } from '@inertiajs/react';
import type { SharedProps } from '../types';

export default function Flash() {
    const { flash } = usePage<SharedProps>().props;
    return (
        <div className="space-y-3">
            {flash.status && (
                <div role="status" className="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-900">
                    {flash.status}
                </div>
            )}
            {flash.error && (
                <div role="alert" className="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
                    {flash.error}
                </div>
            )}
            {flash.invitation_url && (
                <div role="status" className="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                    <p className="font-semibold">Link di attivazione per il primo amministratore</p>
                    <p className="mt-1">
                        Viene mostrato una sola volta e non è salvato in chiaro. Consegnalo al destinatario tramite un canale sicuro.
                        L'invio automatico via email arriva con la Fase 2.
                    </p>
                    <input
                        readOnly
                        aria-label="Link di attivazione"
                        value={flash.invitation_url}
                        onFocus={(e) => e.currentTarget.select()}
                        className="mt-2 w-full rounded border border-amber-300 bg-white px-2 py-1 font-mono text-xs"
                    />
                </div>
            )}
            {flash.access_link && (
                <div role="status" className="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                    <p className="font-semibold">Link di accesso da consegnare all'utente</p>
                    <p className="mt-1">
                        L'invio email non è configurato o non è riuscito. Il link è mostrato una sola volta e vale per un solo utilizzo: consegnalo
                        tramite un canale sicuro.
                    </p>
                    <input
                        readOnly
                        aria-label="Link di accesso"
                        value={flash.access_link}
                        onFocus={(e) => e.currentTarget.select()}
                        className="mt-2 w-full rounded border border-amber-300 bg-white px-2 py-1 font-mono text-xs"
                    />
                </div>
            )}
        </div>
    );
}
