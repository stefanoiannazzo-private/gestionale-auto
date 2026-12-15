import { Head, Link, router, usePage } from '@inertiajs/react';
import { useCallback, useState, type FormEvent } from 'react';
import ConfirmDialog, { TrashIcon } from '../../../Components/ConfirmDialog';
import { Button, Card, EmptyState, Pagination, StatusBadge, formatDate } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { Paginated, SharedProps } from '../../../types';

type Row = {
    id: number;
    status: string;
    status_label: string;
    sale_date: string | null;
    final_price: string | null;
    customer: { id: number; name: string };
    vehicle: { id: number; title: string; plate: string | null };
    documents_count: number;
    can_delete: boolean;
};
type Props = { sales: Paginated<Row>; filters: { stato: string | null; q: string }; statusOptions: Array<{ value: string; label: string }> };

export default function Index({ sales, filters, statusOptions }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/pratiche`;
    const [q, setQ] = useState(filters.q ?? '');
    const [stato, setStato] = useState(filters.stato ?? '');

    function apply(next?: { stato?: string }) {
        const s = next?.stato ?? stato;
        router.get(base, { q: q || undefined, stato: s || undefined }, { preserveState: true, replace: true });
    }
    const [toDelete, setToDelete] = useState<Row | null>(null);
    const [deleting, setDeleting] = useState(false);
    const closeDialog = useCallback(() => setToDelete(null), []);
    const anyDeletable = sales.data.some((s) => s.can_delete);

    function destroy() {
        if (!toDelete) return;
        router.delete(`${base}/${toDelete.id}`, {
            data: { q: filters.q || undefined, stato: filters.stato || undefined },
            preserveScroll: true,
            onStart: () => setDeleting(true),
            onFinish: () => {
                setDeleting(false);
                setToDelete(null);
            },
        });
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        apply();
    }

    return (
        <GestionaleLayout
            title="Pratiche di vendita"
            actions={
                <Link href={`${base}/nuova`} className="rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">
                    Nuova pratica
                </Link>
            }
        >
            <Head title="Pratiche di vendita" />
            <Card>
                <form onSubmit={submit} role="search" className="mb-4 flex flex-wrap items-end gap-3">
                    <div className="min-w-60 grow">
                        <label htmlFor="q" className="block text-sm font-medium">
                            Cerca
                        </label>
                        <input id="q" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Cliente, veicolo, targa" className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm" />
                    </div>
                    <div>
                        <label htmlFor="stato" className="block text-sm font-medium">
                            Stato
                        </label>
                        <select
                            id="stato"
                            value={stato}
                            onChange={(e) => {
                                setStato(e.target.value);
                                apply({ stato: e.target.value });
                            }}
                            className="mt-1 rounded-md border border-neutral-300 px-3 py-2 text-sm"
                        >
                            <option value="">Tutte</option>
                            {statusOptions.map((o) => (
                                <option key={o.value} value={o.value}>
                                    {o.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <Button type="submit" variant="secondary">
                        Cerca
                    </Button>
                </form>

                {sales.data.length === 0 ? (
                    <EmptyState>{filters.q || filters.stato ? 'Nessuna pratica corrisponde alla ricerca.' : 'Nessuna pratica. Si crea da qui, dalla scheda del veicolo o da quella del cliente.'}</EmptyState>
                ) : (
                    <ul className="divide-y divide-neutral-100">
                        {sales.data.map((s) => (
                            <li key={s.id} className="flex items-center gap-2">
                                <Link href={`${base}/${s.id}`} className="flex min-w-0 grow flex-wrap items-center justify-between gap-3 py-3 hover:bg-neutral-50">
                                    <div className="min-w-0">
                                        <p className="font-medium text-brand-800">
                                            Pratica n. {s.id} · {s.customer.name}
                                        </p>
                                        <p className="text-xs text-neutral-600">
                                            {s.vehicle.title}
                                            {s.vehicle.plate ? ` · ${s.vehicle.plate}` : ''}
                                            {' · '}
                                            {s.documents_count === 1 ? '1 allegato' : `${s.documents_count} allegati`}
                                        </p>
                                    </div>
                                    <div className="flex flex-col items-start gap-1 text-sm sm:items-end">
                                        <StatusBadge status={s.status} label={s.status_label} />
                                        <span className="text-xs text-neutral-700">
                                            {s.sale_date ? formatDate(s.sale_date) : 'data da indicare'}
                                            {s.final_price ? ` · ${s.final_price}` : ''}
                                        </span>
                                    </div>
                                </Link>
                                {anyDeletable && (
                                    <div className="flex w-10 shrink-0 justify-end">
                                        {s.can_delete && (
                                            <button
                                                type="button"
                                                onClick={() => setToDelete(s)}
                                                title="Cancella la pratica"
                                                aria-label={`Cancella la pratica n. ${s.id}`}
                                                className="flex h-9 w-9 items-center justify-center rounded-md text-neutral-500 transition hover:bg-red-50 hover:text-red-700 focus-visible:outline-2 focus-visible:outline-red-700"
                                            >
                                                <TrashIcon className="h-5 w-5" />
                                            </button>
                                        )}
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination meta={sales} />
            </Card>
            <ConfirmDialog
                open={toDelete !== null}
                title={toDelete ? `Cancellare la pratica n. ${toDelete.id}?` : ''}
                confirmLabel="Cancella"
                processing={deleting}
                onConfirm={destroy}
                onClose={closeDialog}
            >
                {toDelete && (
                    <>
                        <p>
                            <strong>{toDelete.customer.name}</strong>
                            {toDelete.vehicle.title && toDelete.vehicle.title !== '—' ? ` · ${toDelete.vehicle.title}` : ''}
                            {toDelete.vehicle.plate ? ` · ${toDelete.vehicle.plate}` : ''}
                        </p>
                        <p>
                            La pratica annullata sparisce dall'elenco, dalla scheda del cliente e da quella del veicolo
                            {toDelete.documents_count > 0 ? `, insieme ${toDelete.documents_count === 1 ? 'al suo allegato' : `ai suoi ${toDelete.documents_count} allegati`} e all'eventuale contratto` : ''}. Il veicolo non cambia stato.
                        </p>
                        <p className="font-medium text-red-800">L'operazione non si può annullare. Nel registro attività resterà traccia della cancellazione.</p>
                    </>
                )}
            </ConfirmDialog>
        </GestionaleLayout>
    );
}
