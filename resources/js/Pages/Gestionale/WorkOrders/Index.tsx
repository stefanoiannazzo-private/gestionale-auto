import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { CostCell, DeleteWork, ReleaseDate, WorkLink, WorkStatus, workToDelete, type WorkRow } from '../../../Components/costs';
import { Button, Card, Checkbox, EmptyState, Pagination } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { Paginated, SharedProps } from '../../../types';

type Option = { value: string; label: string };
type Props = {
    works: Paginated<WorkRow>;
    filters: { stato: string; in_ritardo: boolean; fornitore: number | null; q: string };
    statusOptions: Option[];
    suppliers: Option[];
    overdueCount: number;
};

export default function Index({ works, filters, statusOptions, suppliers, overdueCount }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/lavorazioni`;
    const [q, setQ] = useState(filters.q ?? '');
    const [f, setF] = useState({ stato: filters.stato, in_ritardo: filters.in_ritardo, fornitore: filters.fornitore ? String(filters.fornitore) : '' });

    function apply(next: Partial<typeof f> = {}) {
        const v = { ...f, ...next };
        setF(v);
        router.get(base, { q: q || undefined, stato: v.stato === 'aperte' ? undefined : v.stato, in_ritardo: v.in_ritardo ? 1 : undefined, fornitore: v.fornitore || undefined }, { preserveState: true, replace: true });
    }
    function submit(e: FormEvent) {
        e.preventDefault();
        apply();
    }

    return (
        <GestionaleLayout title="Lavorazioni">
            <Head title="Lavorazioni" />
            {overdueCount > 0 && !filters.in_ritardo && (
                <div role="status" className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
                    <span>
                        <strong>{overdueCount === 1 ? '1 lavorazione' : `${overdueCount} lavorazioni`}</strong> con la data di rilascio superata.
                    </span>
                    <button type="button" className="font-semibold underline" onClick={() => apply({ in_ritardo: true, stato: 'aperte' })}>
                        Mostra solo queste
                    </button>
                </div>
            )}
            <Card>
                <form onSubmit={submit} role="search" className="mb-4 flex flex-wrap items-end gap-3">
                    <div className="min-w-56 grow">
                        <label htmlFor="q" className="block text-sm font-medium">
                            Cerca
                        </label>
                        <input id="q" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Descrizione, veicolo, targa" className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm" />
                    </div>
                    <div>
                        <label htmlFor="stato" className="block text-sm font-medium">
                            Stato
                        </label>
                        <select id="stato" value={f.stato} onChange={(e) => apply({ stato: e.target.value })} className="mt-1 rounded-md border border-neutral-300 px-3 py-2 text-sm">
                            <option value="aperte">Da iniziare e in corso</option>
                            {statusOptions.map((o) => (
                                <option key={o.value} value={o.value}>
                                    {o.label}
                                </option>
                            ))}
                            <option value="tutte">Tutte</option>
                        </select>
                    </div>
                    <div>
                        <label htmlFor="fornitore" className="block text-sm font-medium">
                            Fornitore
                        </label>
                        <select id="fornitore" value={f.fornitore} onChange={(e) => apply({ fornitore: e.target.value })} className="mt-1 max-w-56 rounded-md border border-neutral-300 px-3 py-2 text-sm">
                            <option value="">Tutti</option>
                            {suppliers.map((o) => (
                                <option key={o.value} value={o.value}>
                                    {o.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <Button type="submit" variant="secondary">
                        Cerca
                    </Button>
                    <div className="w-full">
                        <Checkbox label="Solo con scadenza superata" checked={f.in_ritardo} onChange={(v) => apply({ in_ritardo: v })} />
                    </div>
                </form>

                {works.data.length === 0 ? (
                    <EmptyState>Nessuna lavorazione corrisponde ai filtri. Le lavorazioni si registrano dalla scheda del veicolo, sezione «Costi e lavori».</EmptyState>
                ) : (
                    <ul className="divide-y divide-neutral-100">
                        {works.data.map((w) => (
                            <li key={w.id} className={w.overdue ? '-mx-2 rounded-md bg-red-50 px-2' : ''}>
                                <div className="flex flex-wrap items-start justify-between gap-3 py-3">
                                    <div className="min-w-0">
                                        <p className="text-sm">
                                            <WorkLink w={w} base={gestionalePath}>
                                                {w.description}
                                            </WorkLink>
                                        </p>
                                        <p className="text-xs text-neutral-600">
                                            {w.vehicle && (
                                                <Link href={`${gestionalePath}/veicoli/${w.vehicle.id}#costi`} className="hover:underline">
                                                    {w.vehicle.title}
                                                    {w.vehicle.plate ? ` · ${w.vehicle.plate}` : ''}
                                                </Link>
                                            )}
                                            {w.supplier && ` · ${w.supplier.name}`}
                                        </p>
                                        <p className="mt-1 text-xs">
                                            <ReleaseDate w={w} />
                                        </p>
                                    </div>
                                    <div className="flex items-start gap-2">
                                        <div className="flex flex-col items-start gap-1 text-sm sm:items-end">
                                            <WorkStatus w={w} />
                                            <CostCell cost={w.cost} />
                                        </div>
                                        <DeleteWork work={workToDelete(w)} base={gestionalePath} />
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination meta={works} />
            </Card>
        </GestionaleLayout>
    );
}
