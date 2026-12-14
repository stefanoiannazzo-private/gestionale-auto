import { Link } from "@inertiajs/react";
import { EmptyState, StatusBadge, formatDate } from "./ui";

export type SaleHistoryRow = {
    id: number;
    status: string;
    status_label: string;
    sale_date: string | null;
    final_price: string | null;
    customer: { id: number; name: string };
    vehicle: { id: number; title: string; plate: string | null };
    can_open: boolean;
    documents: Array<{
        id: number;
        name: string;
        description: string | null;
        url: string | null;
    }>;
    contract: {
        signed: boolean;
        total: string | null;
        url: string | null;
    } | null;
};

/**
 * Storico vendite: una scheda per pratica con il suo veicolo (o cliente) e i suoi allegati.
 * Cliente e veicolo mostrano gli stessi record della stessa pratica.
 */
export function SaleHistory({
    sales,
    base,
    show,
    empty,
}: {
    sales: SaleHistoryRow[];
    base: string;
    show: "vehicle" | "customer";
    empty: string;
}) {
    if (sales.length === 0) return <EmptyState>{empty}</EmptyState>;
    return (
        <ul className="space-y-3">
            {sales.map((s) => (
                <li
                    key={s.id}
                    className="rounded-md border border-neutral-200 p-3"
                >
                    <div className="flex flex-wrap items-start justify-between gap-2">
                        <div className="min-w-0 text-sm">
                            {s.can_open ? (
                                <Link
                                    href={`${base}/pratiche/${s.id}`}
                                    className="font-semibold text-brand-800 hover:underline"
                                >
                                    Pratica n. {s.id}
                                </Link>
                            ) : (
                                <span className="font-semibold">
                                    Pratica n. {s.id}
                                </span>
                            )}
                            <span className="text-neutral-600">
                                {" · "}
                                {show === "vehicle" ? (
                                    <Link
                                        href={`${base}/veicoli/${s.vehicle.id}`}
                                        className="hover:underline"
                                    >
                                        {s.vehicle.title}
                                        {s.vehicle.plate
                                            ? ` · ${s.vehicle.plate}`
                                            : ""}
                                    </Link>
                                ) : (
                                    <Link
                                        href={`${base}/clienti/${s.customer.id}`}
                                        className="hover:underline"
                                    >
                                        {s.customer.name}
                                    </Link>
                                )}
                            </span>
                            <p className="mt-0.5 text-xs text-neutral-600">
                                {s.sale_date
                                    ? `Data di vendita ${formatDate(s.sale_date)}`
                                    : "Data di vendita non indicata"}
                                {s.final_price &&
                                    ` · prezzo definitivo ${s.final_price}`}
                            </p>
                        </div>
                        <StatusBadge status={s.status} label={s.status_label} />
                    </div>
                    {s.contract && (
                        <p className="mt-2 text-sm">
                            {s.contract.url ? (
                                <a
                                    href={s.contract.url}
                                    target="_blank"
                                    rel="noopener"
                                    className="font-medium text-brand-800 hover:underline"
                                >
                                    📝{" "}
                                    {s.contract.signed
                                        ? "Contratto firmato"
                                        : "Contratto (da firmare)"}
                                </a>
                            ) : (
                                <span className="font-medium">
                                    📝{" "}
                                    {s.contract.signed
                                        ? "Contratto firmato"
                                        : "Contratto (da firmare)"}
                                </span>
                            )}
                            {s.contract.total && (
                                <span className="text-neutral-600">
                                    {" "}
                                    · prezzo totale {s.contract.total}
                                </span>
                            )}
                        </p>
                    )}
                    {s.documents.length > 0 ? (
                        <ul className="mt-2 flex flex-wrap gap-2">
                            {s.documents.map((d) => (
                                <li key={d.id}>
                                    {d.url ? (
                                        <a
                                            href={d.url}
                                            className="inline-block rounded border border-neutral-200 bg-neutral-50 px-2 py-1 text-xs text-brand-800 hover:underline"
                                            title={d.description ?? undefined}
                                        >
                                            📄 {d.name}
                                        </a>
                                    ) : (
                                        <span className="inline-block rounded border border-neutral-200 bg-neutral-50 px-2 py-1 text-xs">
                                            📄 {d.name}
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="mt-2 text-xs text-neutral-500">
                            Nessun allegato.
                        </p>
                    )}
                </li>
            ))}
        </ul>
    );
}
