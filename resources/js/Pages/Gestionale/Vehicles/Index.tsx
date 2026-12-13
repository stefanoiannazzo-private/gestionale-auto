import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Button, Card, EmptyState, Pagination, StatusBadge, formatNumber } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { Paginated, SharedProps } from '../../../types';

type Row = {
    id: number;
    title: string;
    has_title: boolean;
    type_label: string;
    plate: string | null;
    year: number | null;
    mileage_km: number | null;
    price: string | null;
    commercial_status: string;
    commercial_label: string;
    editorial_status: string;
    editorial_label: string;
    missing_count: number;
    thumb: string | null;
};
type Option = { value: string; label: string };
type Filters = { q: string; tipo: string | null; stato: string | null; scheda: string | null };
type Props = { vehicles: Paginated<Row>; filters: Filters; options: { types: Option[]; commercial: Option[] } };

function FilterSelect({ id, label, value, options, onChange }: { id: string; label: string; value: string; options: Option[]; onChange: (v: string) => void }) {
    return (
        <div>
            <label htmlFor={id} className="block text-sm font-medium">
                {label}
            </label>
            <select id={id} value={value} onChange={(e) => onChange(e.target.value)} className="mt-1 rounded-md border border-neutral-300 px-3 py-2 text-sm">
                {options.map((o) => (
                    <option key={o.value} value={o.value}>
                        {o.label}
                    </option>
                ))}
            </select>
        </div>
    );
}

export default function Index({ vehicles, filters, options }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/veicoli`;
    const [q, setQ] = useState(filters.q ?? '');
    const [v, setV] = useState({ tipo: filters.tipo ?? '', stato: filters.stato ?? '', scheda: filters.scheda ?? '' });

    function apply(next: Partial<typeof v> = {}) {
        const f = { ...v, ...next };
        setV(f);
        router.get(base, { q: q || undefined, tipo: f.tipo || undefined, stato: f.stato || undefined, scheda: f.scheda || undefined }, { preserveState: true, replace: true });
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        apply();
    }

    const filtered = Boolean(filters.q || filters.tipo || filters.stato || filters.scheda);

    return (
        <GestionaleLayout
            title="Veicoli"
            actions={
                <Link href={`${base}/nuovo`} className="rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">
                    Nuovo veicolo
                </Link>
            }
        >
            <Head title="Veicoli" />
            <Card>
                <form onSubmit={submit} role="search" className="mb-4 flex flex-wrap items-end gap-3">
                    <div className="min-w-60 grow">
                        <label htmlFor="q" className="block text-sm font-medium">
                            Cerca
                        </label>
                        <input
                            id="q"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Titolo, targa, telaio, marca o modello"
                            className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <FilterSelect id="tipo" label="Tipologia" value={v.tipo} options={[{ value: '', label: 'Tutte' }, ...options.types]} onChange={(x) => apply({ tipo: x })} />
                    <FilterSelect id="stato" label="Stato" value={v.stato} options={[{ value: '', label: 'Tutti' }, ...options.commercial]} onChange={(x) => apply({ stato: x })} />
                    <FilterSelect
                        id="scheda"
                        label="Scheda"
                        value={v.scheda}
                        options={[
                            { value: '', label: 'Bozze e pronte' },
                            { value: 'draft', label: 'Solo bozze' },
                            { value: 'ready', label: 'Solo pronte' },
                            { value: 'archived', label: 'Archiviate' },
                        ]}
                        onChange={(x) => apply({ scheda: x })}
                    />
                    <Button type="submit" variant="secondary">
                        Cerca
                    </Button>
                </form>

                {vehicles.data.length === 0 ? (
                    <EmptyState>{filtered ? 'Nessun veicolo corrisponde alla ricerca.' : 'Nessun veicolo registrato. Inizia con «Nuovo veicolo».'}</EmptyState>
                ) : (
                    <ul className="divide-y divide-neutral-100">
                        {vehicles.data.map((r) => (
                            <li key={r.id}>
                                <Link href={`${base}/${r.id}`} className="flex items-center gap-4 py-3 hover:bg-neutral-50">
                                    <div className="h-16 w-24 shrink-0 overflow-hidden rounded-md bg-neutral-100">
                                        {r.thumb ? (
                                            <img src={r.thumb} alt="" className="h-full w-full object-cover" loading="lazy" />
                                        ) : (
                                            <span className="flex h-full items-center justify-center text-[11px] text-neutral-500">Nessuna foto</span>
                                        )}
                                    </div>
                                    <div className="min-w-0 grow">
                                        <p className={r.has_title ? 'truncate font-medium text-brand-800' : 'truncate font-medium text-neutral-600 italic'}>{r.title}</p>
                                        <p className="mt-0.5 truncate text-xs text-neutral-600">
                                            {[r.type_label, r.plate, r.year, r.mileage_km !== null ? `${formatNumber(r.mileage_km)} km` : null].filter(Boolean).join(' · ')}
                                        </p>
                                        <div className="mt-1 flex flex-wrap gap-1.5 sm:hidden">
                                            <StatusBadge status={r.commercial_status} label={r.commercial_label} />
                                            <StatusBadge status={r.editorial_status} label={r.editorial_label} />
                                        </div>
                                    </div>
                                    <div className="hidden shrink-0 text-right sm:block">
                                        <p className="text-sm font-semibold">{r.price ?? <span className="font-normal text-neutral-500">Prezzo da definire</span>}</p>
                                        <div className="mt-1 flex justify-end gap-1.5">
                                            <StatusBadge status={r.commercial_status} label={r.commercial_label} />
                                            <StatusBadge status={r.editorial_status} label={r.editorial_label} />
                                        </div>
                                        {r.missing_count > 0 && r.editorial_status !== 'archived' && (
                                            <p className="mt-1 text-xs text-amber-800">
                                                {r.missing_count === 1 ? '1 dato da completare' : `${r.missing_count} dati da completare`}
                                            </p>
                                        )}
                                    </div>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination meta={vehicles} />
            </Card>
        </GestionaleLayout>
    );
}
