import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Button, Card, Checkbox, EmptyState, Pagination } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { Paginated, SharedProps } from '../../../types';

type Row = { id: number; name: string; kind: string; kind_label: string; vat_or_tax: string | null; phone: string | null; email: string | null; city: string | null; archived: boolean };
type Props = { customers: Paginated<Row>; filters: { q: string; tipo: string | null; archiviati: boolean } };

export default function Index({ customers, filters }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/clienti`;
    const [q, setQ] = useState(filters.q ?? '');
    const [tipo, setTipo] = useState(filters.tipo ?? '');
    const [archiviati, setArchiviati] = useState(filters.archiviati);

    function apply(next?: Partial<{ q: string; tipo: string; archiviati: boolean }>) {
        const v = { q, tipo, archiviati, ...next };
        router.get(base, { q: v.q || undefined, tipo: v.tipo || undefined, archiviati: v.archiviati ? 1 : undefined }, { preserveState: true, replace: true });
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        apply();
    }

    return (
        <GestionaleLayout
            title="Clienti"
            actions={
                <Link href={`${base}/nuovo`} className="rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">
                    Nuovo cliente
                </Link>
            }
        >
            <Head title="Clienti" />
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
                            placeholder="Nome, ragione sociale, P.IVA, codice fiscale, email, telefono"
                            className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label htmlFor="tipo" className="block text-sm font-medium">
                            Tipo
                        </label>
                        <select
                            id="tipo"
                            value={tipo}
                            onChange={(e) => {
                                setTipo(e.target.value);
                                apply({ tipo: e.target.value });
                            }}
                            className="mt-1 rounded-md border border-neutral-300 px-3 py-2 text-sm"
                        >
                            <option value="">Tutti</option>
                            <option value="private">Privati</option>
                            <option value="company">Aziende</option>
                        </select>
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

                {customers.data.length === 0 ? (
                    <EmptyState>{filters.q || filters.tipo ? 'Nessun cliente corrisponde alla ricerca.' : archiviati ? 'Nessun cliente archiviato.' : 'Nessun cliente registrato. Inizia con «Nuovo cliente».'}</EmptyState>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="text-xs uppercase text-neutral-500">
                                <tr>
                                    <th scope="col" className="py-2 pr-4">Cliente</th>
                                    <th scope="col" className="hidden py-2 pr-4 sm:table-cell">P.IVA / C.F.</th>
                                    <th scope="col" className="py-2 pr-4">Comune</th>
                                    <th scope="col" className="hidden py-2 sm:table-cell">Contatti</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {customers.data.map((c) => (
                                    <tr key={c.id}>
                                        <td className="py-2 pr-4">
                                            <Link href={`${base}/${c.id}`} className="font-medium text-brand-800 hover:underline">
                                                {c.name}
                                            </Link>
                                            <div className="text-xs text-neutral-500">{c.kind_label}</div>
                                            {c.phone && <div className="text-xs text-neutral-600 sm:hidden">{c.phone}</div>}
                                        </td>
                                        <td className="hidden py-2 pr-4 font-mono text-xs sm:table-cell">{c.vat_or_tax ?? '—'}</td>
                                        <td className="py-2 pr-4">{c.city ?? '—'}</td>
                                        <td className="hidden py-2 text-xs sm:table-cell">
                                            {c.phone && <div>{c.phone}</div>}
                                            {c.email && <div className="text-neutral-600">{c.email}</div>}
                                            {!c.phone && !c.email && '—'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination meta={customers} />
            </Card>
        </GestionaleLayout>
    );
}
