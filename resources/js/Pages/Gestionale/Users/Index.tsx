import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Button, Card, EmptyState, formatDateTime, Pagination, StatusBadge } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { Paginated, SharedProps } from '../../../types';

type Row = { id: number; name: string; email: string; role_label: string; status: string; status_label: string; last_login_at: string | null };
type Props = { users: Paginated<Row>; filters: { q: string; stato: string | null }; statuses: Array<{ value: string; label: string }> };

export default function Index({ users, filters, statuses }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/utenti`;
    const [q, setQ] = useState(filters.q ?? '');
    const [stato, setStato] = useState(filters.stato ?? '');

    function search(e: FormEvent) {
        e.preventDefault();
        router.get(base, { q: q || undefined, stato: stato || undefined }, { preserveState: true, replace: true });
    }

    return (
        <GestionaleLayout
            title="Utenti"
            actions={
                <Link href={`${base}/nuovo`} className="rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">
                    Invita utente
                </Link>
            }
        >
            <Head title="Utenti" />
            <Card>
                <form onSubmit={search} className="mb-4 flex flex-wrap items-end gap-3" role="search">
                    <div className="grow">
                        <label htmlFor="q" className="block text-sm font-medium">
                            Cerca
                        </label>
                        <input id="q" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nome o email" className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm" />
                    </div>
                    <div>
                        <label htmlFor="stato" className="block text-sm font-medium">
                            Stato
                        </label>
                        <select id="stato" value={stato} onChange={(e) => setStato(e.target.value)} className="mt-1 rounded-md border border-neutral-300 px-3 py-2 text-sm">
                            <option value="">Tutti</option>
                            {statuses.map((s) => (
                                <option key={s.value} value={s.value}>
                                    {s.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <Button type="submit" variant="secondary">
                        Filtra
                    </Button>
                </form>

                {users.data.length === 0 ? (
                    <EmptyState>Nessun utente corrisponde ai filtri.</EmptyState>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="text-xs uppercase text-neutral-500">
                                <tr>
                                    <th scope="col" className="py-2 pr-4">Nome</th>
                                    <th scope="col" className="py-2 pr-4">Ruolo</th>
                                    <th scope="col" className="py-2 pr-4">Ultimo accesso</th>
                                    <th scope="col" className="py-2">Stato</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {users.data.map((u) => (
                                    <tr key={u.id}>
                                        <td className="py-2 pr-4">
                                            <Link href={`${base}/${u.id}`} className="font-medium text-brand-800 hover:underline">
                                                {u.name}
                                            </Link>
                                            <div className="text-xs text-neutral-500">{u.email}</div>
                                        </td>
                                        <td className="py-2 pr-4">{u.role_label}</td>
                                        <td className="py-2 pr-4">{formatDateTime(u.last_login_at)}</td>
                                        <td className="py-2">
                                            <StatusBadge status={u.status} label={u.status_label} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination meta={users} />
            </Card>
        </GestionaleLayout>
    );
}
