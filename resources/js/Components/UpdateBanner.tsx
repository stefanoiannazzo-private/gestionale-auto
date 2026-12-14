import { usePage } from "@inertiajs/react";
import { useEffect, useState } from "react";

const EVERY_MS = 2 * 60 * 1000;

/**
 * Avviso di nuova versione: confronta la versione degli asset caricata con quella pubblicata
 * (controllo ogni 2 minuti e quando si torna sulla scheda). Il bottone ricarica la pagina.
 */
export function UpdateBanner({ url }: { url: string }) {
    const loaded = usePage().version;
    const [available, setAvailable] = useState(false);

    useEffect(() => {
        if (!loaded) return;
        let stopped = false;
        const check = async () => {
            if (stopped || document.visibilityState !== "visible") return;
            try {
                const res = await fetch(url, {
                    headers: { Accept: "application/json" },
                    cache: "no-store",
                    credentials: "same-origin",
                });
                if (!res.ok) return;
                const data = (await res.json()) as { version: string | null };
                if (data.version && data.version !== loaded) setAvailable(true);
            } catch {
                // rete assente: si riprova al prossimo giro
            }
        };
        const timer = window.setInterval(check, EVERY_MS);
        document.addEventListener("visibilitychange", check);
        window.addEventListener("focus", check);
        return () => {
            stopped = true;
            window.clearInterval(timer);
            document.removeEventListener("visibilitychange", check);
            window.removeEventListener("focus", check);
        };
    }, [loaded, url]);

    if (!available) return null;

    return (
        <div
            role="status"
            className="fixed inset-x-0 top-3 z-50 mx-auto flex w-fit max-w-[95vw] flex-wrap items-center justify-center gap-3 rounded-lg bg-brand-700 px-5 py-3 text-sm text-white shadow-lg"
        >
            <span className="font-medium">
                Ci sono nuovi aggiornamenti del gestionale.
            </span>
            <button
                type="button"
                onClick={() => window.location.reload()}
                className="rounded-md bg-white px-4 py-1.5 font-semibold text-brand-800 hover:bg-neutral-100"
            >
                AGGIORNA
            </button>
        </div>
    );
}
