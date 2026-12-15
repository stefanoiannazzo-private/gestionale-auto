import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { EmptyState, StatusBadge } from '../../../Components/ui';
import { NavIcon } from '../../../Components/navIcons';
import AdminLayout from '../../../Layouts/AdminLayout';
import type { Paginated } from '../../../types';
import { enterAsSupport } from '../Platform/support';

type TenantRow = {
    id: number;
    name: string;
    slug: string;
    status: string;
    status_label: string;
    primary_host: string | null;
    can_support: boolean;
    admins: Array<{ name: string; email: string }>;
    users: number;
    vehicles: number;
    customers: number;
    sales: number;
    created_at: string | null;
};

type Props = {
    tenants: Paginated<TenantRow>;
    filters: { stato: string; q: string };
    statuses: Array<{ value: string; label: string }>;
    kpis: { total: number; active: number; pending: number; suspended: number; users: number };
};

export default function Index({ tenants, filters, statuses, kpis }: Props) {
    const [q, setQ] = useState(filters.q);
    const go = (over: Partial<Props['filters']>) => {
        const next = { ...filters, q, ...over };
        router.get('/admin/tenants', Object.fromEntries(Object.entries(next).filter(([, v]) => v !== '')), { preserveState: true, preserveScroll: true });
    };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        go({});
    };
    const cards = [
        { label: 'Rivenditori', value: kpis.total, stato: '' },
        { label: 'Attivi', value: kpis.active, stato: 'active' },
        { label: 'Da attivare', value: kpis.pending, stato: 'pending' },
        { label: 'Sospesi', value: kpis.suspended, stato: 'suspended' },
        { label: 'Utenti totali', value: kpis.users, stato: null },
    ];

    return (
        <AdminLayout
            title="Rivenditori"
            description="I rivenditori che usano la piattaforma. Da qui li attivi o sospendi, vedi chi li amministra ed entri nel loro gestionale come assistente."
            actions={
                <Link href="/admin/tenants/create" className="inline-flex items-center gap-2 rounded-lg bg-brand-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-800">
                    <NavIcon name="plus" className="h-4 w-4" />
                    Nuovo rivenditore
                </Link>
            }
        >
            <Head title="Rivenditori" />
            <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
                {cards.map((k) => {
                    const active = k.stato !== null && filters.stato === k.stato;
                    const body = (
                        <>
                            <p className="text-sm text-neutral-600">{k.label}</p>
                            <p className="mt-1 text-3xl font-bold tabular-nums">{k.value}</p>
                        </>
                    );
                    return k.stato === null ? (
                        <div key={k.label} className="rounded-xl border border-neutral-200 bg-white p-4 shadow-sm">
                            {body}
                        </div>
                    ) : (
                        <button
                            key={k.label}
                            type="button"
                            onClick={() => go({ stato: k.stato! })}
                            aria-pressed={active}
                            className={`rounded-xl border bg-white p-4 text-left shadow-sm hover:border-brand-300 ${active ? 'border-brand-600 ring-2 ring-brand-100' : 'border-neutral-200'}`}
                        >
                            {body}
                        </button>
                    );
                })}
            </div>

            <section className="rounded-xl border border-neutral-200 bg-white shadow-sm">
                <form onSubmit={submit} className="flex flex-wrap items-end gap-3 border-b border-neutral-200 p-4">
                    <label className="min-w-[14rem] flex-1 text-sm">
                        <span className="font-medium">Cerca</span>
                        <input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Nome del rivenditore"
                            className="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label className="text-sm">
                        <span className="font-medium">Stato</span>
                        <select value={filters.stato} onChange={(e) => go({ stato: e.target.value })} className="mt-1 block rounded-md border border-neutral-300 bg-white px-3 py-2 text-sm">
                            <option value="">Tutti</option>
                            {statuses.map((s) => (
                                <option key={s.value} value={s.value}>
                                    {s.label}
                                </option>
                            ))}
                        </select>
                    </label>
                    <button type="submit" className="rounded-md border border-neutral-300 px-4 py-2 text-sm font-semibold hover:bg-neutral-50">
                        Cerca
                    </button>
                </form>

                {tenants.data.length === 0 ? (
                    <div className="p-4">
                        <EmptyState>Nessun rivenditore con questi filtri.</EmptyState>
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[64rem] text-sm">
                            <thead>
                                <tr className="border-b border-neutral-200 bg-neutral-50 text-left text-xs uppercase tracking-wide text-neutral-500">
                                    <th className="px-4 py-2.5 font-semibold">Rivenditore</th>
                                    <th className="px-3 py-2.5 font-semibold">Amministratori</th>
                                    <th className="px-3 py-2.5 font-semibold">Stato</th>
                                    <th className="px-3 py-2.5 text-right font-semibold">Utenti</th>
                                    <th className="px-3 py-2.5 text-right font-semibold">Veicoli</th>
                                    <th className="px-3 py-2.5 text-right font-semibold">Clienti</th>
                                    <th className="px-3 py-2.5 text-right font-semibold">Pratiche</th>
                                    <th className="px-3 py-2.5 font-semibold">Creato</th>
                                    <th className="px-4 py-2.5" />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-100">
                                {tenants.data.map((t) => (
                                    <tr key={t.id} className="align-top hover:bg-neutral-50/60">
                                        <td className="px-4 py-3">
                                            <Link href={`/admin/tenants/${t.id}`} className="font-semibold text-brand-800 hover:underline">
                                                {t.name}
                                            </Link>
                                            <span className="block font-mono text-xs text-neutral-500">{t.primary_host ?? t.slug}</span>
                                        </td>
                                        <td className="px-3 py-3">
                                            {t.admins.length === 0 ? (
                                                <span className="text-neutral-400">—</span>
                                            ) : (
                                                t.admins.map((a) => (
                                                    <span key={a.email} className="block">
                                                        {a.name}
                                                        <span className="block text-xs text-neutral-500">{a.email}</span>
                                                    </span>
                                                ))
                                            )}
                                        </td>
                                        <td className="px-3 py-3">
                                            <StatusBadge status={t.status} label={t.status_label} />
                                        </td>
                                        <td className="px-3 py-3 text-right tabular-nums">
                                            <Link href={`/admin/utenti?rivenditore=${t.id}`} className="hover:underline">
                                                {t.users}
                                            </Link>
                                        </td>
                                        <td className="px-3 py-3 text-right tabular-nums">
                                            <Link href={`/admin/veicoli?rivenditore=${t.id}`} className="hover:underline">
                                                {t.vehicles}
                                            </Link>
                                        </td>
                                        <td className="px-3 py-3 text-right tabular-nums">
                                            <Link href={`/admin/clienti?rivenditore=${t.id}`} className="hover:underline">
                                                {t.customers}
                                            </Link>
                                        </td>
                                        <td className="px-3 py-3 text-right tabular-nums">
                                            <Link href={`/admin/pratiche?rivenditore=${t.id}`} className="hover:underline">
                                                {t.sales}
                                            </Link>
                                        </td>
                                        <td className="px-3 py-3 whitespace-nowrap text-neutral-600">{t.created_at ? new Date(t.created_at).toLocaleDateString('it-IT') : '—'}</td>
                                        <td className="px-4 py-3">
                                            <div className="flex justify-end gap-2">
                                                {t.can_support && (
                                                    <button
                                                        type="button"
                                                        onClick={() => enterAsSupport(t.id)}
                                                        className="rounded-md border border-amber-400 bg-amber-50 px-3 py-1.5 text-xs font-semibold whitespace-nowrap text-amber-950 hover:bg-amber-100"
                                                        title="Entra nel gestionale del rivenditore in modalità assistente"
                                                    >
                                                        Assisti
                                                    </button>
                                                )}
                                                <Link
                                                    href={`/admin/tenants/${t.id}`}
                                                    className="rounded-md border border-neutral-300 px-3 py-1.5 text-xs font-semibold whitespace-nowrap hover:bg-neutral-50"
                                                >
                                                    Gestisci
                                                </Link>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {tenants.last_page > 1 && (
                    <nav aria-label="Paginazione" className="flex items-center justify-between border-t border-neutral-200 p-4 text-sm">
                        {tenants.prev_page_url ? <Link href={tenants.prev_page_url}>← Precedenti</Link> : <span />}
                        <span>
                            Pagina {tenants.current_page} di {tenants.last_page}
                        </span>
                        {tenants.next_page_url ? <Link href={tenants.next_page_url}>Successivi →</Link> : <span />}
                    </nav>
                )}
            </section>
        </AdminLayout>
    );
}
