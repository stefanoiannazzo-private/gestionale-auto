import { Head, Link, router, usePage } from "@inertiajs/react";
import { useState, type FormEvent } from "react";
import {
    Button,
    Card,
    EmptyState,
    Pagination,
    formatDate,
} from "../../../Components/ui";
import GestionaleLayout from "../../../Layouts/GestionaleLayout";
import type { Paginated, SharedProps } from "../../../types";

type Row = {
    id: number;
    sale_id: number;
    customer: { id: number; name: string };
    vehicle: { id: number; title: string; plate: string | null };
    sale_date: string | null;
    total: string | null;
    signed: boolean;
    view_url: string | null;
};
type Props = {
    contracts: Paginated<Row>;
    filters: { q: string; dal: string | null; al: string | null };
};

export default function Index({ contracts, filters }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const [q, setQ] = useState(filters.q ?? "");
    const [dal, setDal] = useState(filters.dal ?? "");
    const [al, setAl] = useState(filters.al ?? "");
    const filtered = Boolean(filters.q || filters.dal || filters.al);

    function submit(e: FormEvent) {
        e.preventDefault();
        router.get(
            `${gestionalePath}/contratti`,
            { q: q || undefined, dal: dal || undefined, al: al || undefined },
            { preserveState: true, replace: true },
        );
    }
    function reset() {
        setQ("");
        setDal("");
        setAl("");
        router.get(`${gestionalePath}/contratti`, {}, { replace: true });
    }

    return (
        <GestionaleLayout title="Contratti">
            <Head title="Contratti" />
            <Card>
                <form
                    onSubmit={submit}
                    role="search"
                    className="mb-4 flex flex-wrap items-end gap-3"
                >
                    <div className="min-w-60 grow">
                        <label
                            htmlFor="q"
                            className="block text-sm font-medium"
                        >
                            Cerca
                        </label>
                        <input
                            id="q"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Nome del cliente, veicolo o targa"
                            className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label
                            htmlFor="dal"
                            className="block text-sm font-medium"
                        >
                            Dal
                        </label>
                        <input
                            id="dal"
                            type="date"
                            value={dal}
                            onChange={(e) => setDal(e.target.value)}
                            className="mt-1 rounded-md border border-neutral-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label
                            htmlFor="al"
                            className="block text-sm font-medium"
                        >
                            Al
                        </label>
                        <input
                            id="al"
                            type="date"
                            value={al}
                            onChange={(e) => setAl(e.target.value)}
                            className="mt-1 rounded-md border border-neutral-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <Button type="submit" variant="secondary">
                        Filtra
                    </Button>
                    {filtered && (
                        <button
                            type="button"
                            onClick={reset}
                            className="px-2 py-2 text-sm text-neutral-600 hover:underline"
                        >
                            Azzera
                        </button>
                    )}
                </form>

                {contracts.data.length === 0 ? (
                    <EmptyState>
                        {filtered
                            ? "Nessun contratto corrisponde ai filtri."
                            : "Nessun contratto. Si genera dalla sezione Contratto di una pratica di vendita."}
                    </EmptyState>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[40rem] text-sm">
                            <thead>
                                <tr className="border-b border-neutral-200 text-left text-neutral-600">
                                    <th className="py-2 pr-4 font-medium">
                                        Acquirente
                                    </th>
                                    <th className="py-2 pr-4 font-medium">
                                        Veicolo venduto
                                    </th>
                                    <th className="py-2 pr-4 font-medium">
                                        Data di vendita
                                    </th>
                                    <th className="py-2 pr-4 text-right font-medium">
                                        Prezzo totale
                                    </th>
                                    <th className="py-2 font-medium">
                                        Contratto
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-100">
                                {contracts.data.map((c) => (
                                    <tr key={c.id}>
                                        <td className="py-3 pr-4">
                                            <Link
                                                href={`${gestionalePath}/clienti/${c.customer.id}`}
                                                className="font-medium text-brand-800 hover:underline"
                                            >
                                                {c.customer.name}
                                            </Link>
                                        </td>
                                        <td className="py-3 pr-4">
                                            <Link
                                                href={`${gestionalePath}/veicoli/${c.vehicle.id}`}
                                                className="text-brand-800 hover:underline"
                                            >
                                                {c.vehicle.title}
                                            </Link>
                                            {c.vehicle.plate && (
                                                <span className="text-neutral-600">
                                                    {" "}
                                                    · {c.vehicle.plate}
                                                </span>
                                            )}
                                        </td>
                                        <td className="py-3 pr-4">
                                            {formatDate(c.sale_date)}
                                        </td>
                                        <td className="py-3 pr-4 text-right font-semibold whitespace-nowrap">
                                            {c.total ?? "—"}
                                        </td>
                                        <td className="py-3">
                                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                                <span
                                                    className={
                                                        c.signed
                                                            ? "rounded bg-green-100 px-2 py-0.5 text-xs text-green-800"
                                                            : "rounded bg-amber-100 px-2 py-0.5 text-xs text-amber-800"
                                                    }
                                                >
                                                    {c.signed
                                                        ? "Firmato"
                                                        : "Da firmare"}
                                                </span>
                                                {c.view_url && (
                                                    <a
                                                        href={c.view_url}
                                                        target="_blank"
                                                        rel="noopener"
                                                        className="text-brand-800 hover:underline"
                                                    >
                                                        PDF
                                                    </a>
                                                )}
                                                <Link
                                                    href={`${gestionalePath}/pratiche/${c.sale_id}`}
                                                    className="text-neutral-600 hover:underline"
                                                >
                                                    Pratica n. {c.sale_id}
                                                </Link>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination meta={contracts} />
            </Card>
        </GestionaleLayout>
    );
}
