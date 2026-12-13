import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Button, Card, Checkbox, EmptyState, Pagination } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { Paginated, SharedProps } from '../../../types';

type Row = { id: number; company_name: string; city: string | null; vat_number: string | null; phone: string | null; email: string | null };
type Props = { suppliers: Paginated<Row>; filters: { q: string; archiviati: boolean } };

export default function Index({ suppliers, filters }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/fornitori`;
    const [q, setQ] = useState(filters.q ?? '');
    const [archiviati, setArchiviati] = useState(filters.archiviati);

    function apply(next?: Partial<{ q: string; archiviati: boolean }>) {
        const v = { q, archiviati, ...next };
        router.get(base, { q: v.q || undefined, archiviati: v.archiviati ? 1 : undefined }, { preserveState: true, replace: true });
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        apply();
    }

    return (
        <GestionaleLayout
            title="Fornitori"
            actions={
                <Link href={`${base}/nuovo`} className="rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">
                    Nuovo fornitore
                </Link>
            }
        >
            <Head title="Fornitori" />
            <Card>
                <form onSubmit={submit} role="search" className="mb-4 flex flex-wrap items-end gap-3">
                    <div className="min-w-60 grow">
                        <label htmlFor="q" className="block text-sm font-medium">
                            Cerca
                        </label>
                        <input id="q" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Ragione sociale, P.IVA, comune, email, telefono" className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm" />
                    </div>
                    <Button type="submit" variant="secondary">
                        Cerca
                    </Button>
                    <div className="w-full">
                        <Checkbox
                            label="Mostra solo archiviati"
                            checked={archiviati}
                            onChange={(v) => {
                                setArchiviati(v);
                                apply({ archiviati: v });
                            }}
                        />
                    </div>
                </form>
                {suppliers.data.length === 0 ? (
                    <EmptyState>{filters.q ? 'Nessun fornitore corrisponde alla ricerca.' : archiviati ? 'Nessun fornitore archiviato.' : 'Nessun fornitore registrato. Inizia con «Nuovo fornitore».'}</EmptyState>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="text-xs uppercase text-neutral-500">
                                <tr>
                                    <th scope="col" className="py-2 pr-4">Fornitore</th>
                                    <th scope="col" className="py-2 pr-4">Comune</th>
                                    <th scope="col" className="hidden py-2 pr-4 sm:table-cell">P.IVA</th>
                                    <th scope="col" className="hidden py-2 sm:table-cell">Contatti</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {suppliers.data.map((s) => (
                                    <tr key={s.id}>
                                        <td className="py-2 pr-4">
                                            <Link href={`${base}/${s.id}`} className="font-medium text-brand-800 hover:underline">
                                                {s.company_name}
                                            </Link>
                                            {s.phone && <div className="text-xs text-neutral-600 sm:hidden">{s.phone}</div>}
                                        </td>
                                        <td className="py-2 pr-4">{s.city ?? '—'}</td>
                                        <td className="hidden py-2 pr-4 font-mono text-xs sm:table-cell">{s.vat_number ?? '—'}</td>
                                        <td className="hidden py-2 text-xs sm:table-cell">
                                            {s.phone && <div>{s.phone}</div>}
                                            {s.email && <div className="text-neutral-600">{s.email}</div>}
                                            {!s.phone && !s.email && '—'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination meta={suppliers} />
            </Card>
        </GestionaleLayout>
    );
}
