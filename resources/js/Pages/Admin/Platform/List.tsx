import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Card, EmptyState, StatusBadge, cx } from '../../../Components/ui';
import AdminLayout from '../../../Layouts/AdminLayout';
import type { Paginated } from '../../../types';
import { enterAsSupport } from './support';

type Kind = 'vehicles' | 'customers' | 'sales' | 'contracts' | 'suppliers' | 'works' | 'users' | 'audit';
type Row = Record<string, string | number | boolean | null> & { id: number; tenant_id: number | null; tenant: string; path?: string };
type Props = {
    kind: Kind;
    title: string;
    page: Paginated<Row>;
    filters: { q: string; rivenditore: string; stato: string; solo: string };
    tenants: Array<{ id: number; name: string }>;
    statuses?: Array<{ value: string; label: string }>;
};

const fmtDate = (v: unknown) => (v ? new Date(String(v).replace(' ', 'T')).toLocaleDateString('it-IT') : '—');
const fmtDateTime = (v: unknown) => (v ? new Date(String(v).replace(' ', 'T')).toLocaleString('it-IT') : '—');
const BASE: Record<Kind, string> = {
    vehicles: '/admin/veicoli',
    customers: '/admin/clienti',
    sales: '/admin/pratiche',
    contracts: '/admin/contratti',
    suppliers: '/admin/fornitori',
    works: '/admin/lavorazioni',
    users: '/admin/utenti',
    audit: '/admin/attivita',
};
const DESCRIPTION: Record<Kind, string> = {
    vehicles: 'Tutti i veicoli in stock di ogni rivenditore, dal più recente.',
    customers: 'Le anagrafiche clienti di ogni rivenditore.',
    sales: 'Le pratiche di vendita di ogni rivenditore, con stato e prezzo finale.',
    contracts: 'I contratti generati da ogni rivenditore e se sono già firmati.',
    suppliers: 'Officine, carrozzerie e altri fornitori di ogni rivenditore.',
    works: 'Le lavorazioni affidate ai fornitori, con stato, rilascio previsto e costo.',
    users: 'Le persone che usano il gestionale, per rivenditore. L’utente tecnico dell’assistenza non compare.',
    audit: 'Tutto ciò che succede sulla piattaforma. In giallo le azioni fatte in modalità assistente.',
};
const SEARCH: Record<Kind, string> = {
    vehicles: 'Titolo, targa, telaio, marca o modello',
    customers: 'Nome, email, telefono, codice fiscale o P. IVA',
    sales: 'Numero pratica, cliente o veicolo',
    contracts: 'Numero pratica, cliente o veicolo',
    suppliers: 'Ragione sociale, città, email, telefono o P. IVA',
    works: 'Descrizione, veicolo, targa o fornitore',
    users: 'Nome o email',
    audit: 'Azione o nome di chi l’ha fatta',
};

const COLUMNS: Record<Kind, Array<{ label: string; cell: (r: Row) => ReactNode; right?: boolean }>> = {
    vehicles: [
        {
            label: 'Veicolo',
            cell: (r) => (
                <>
                    <span className="font-medium">{r.title}</span>
                    {r.plate && <span className="block text-xs text-neutral-500">{r.plate}</span>}
                </>
            ),
        },
        { label: 'Stato', cell: (r) => <StatusBadge status={String(r.status)} label={String(r.status_label)} /> },
        { label: 'Scheda', cell: (r) => r.editorial_label },
        { label: 'Prezzo', cell: (r) => r.price ?? '—', right: true },
        { label: 'Inserito il', cell: (r) => fmtDate(r.created_at) },
    ],
    customers: [
        {
            label: 'Cliente',
            cell: (r) => (
                <>
                    <span className="font-medium">{r.name || '—'}</span>
                    <span className="block text-xs text-neutral-500">
                        {r.kind_label}
                        {r.archived ? ' · archiviato' : ''}
                    </span>
                </>
            ),
        },
        { label: 'Email', cell: (r) => r.email ?? '—' },
        { label: 'Telefono', cell: (r) => r.phone ?? '—' },
        { label: 'Inserito il', cell: (r) => fmtDate(r.created_at) },
    ],
    sales: [
        { label: 'Pratica', cell: (r) => <span className="font-medium">n. {r.id}</span> },
        { label: 'Stato', cell: (r) => <StatusBadge status={String(r.status)} label={String(r.status_label)} /> },
        { label: 'Data', cell: (r) => fmtDate(r.date) },
        { label: 'Cliente', cell: (r) => r.customer ?? '—' },
        { label: 'Veicolo', cell: (r) => r.vehicle ?? '—' },
        { label: 'Prezzo', cell: (r) => r.price ?? '—', right: true },
    ],
    contracts: [
        { label: 'Pratica', cell: (r) => <span className="font-medium">n. {r.sale_id}</span> },
        { label: 'Cliente', cell: (r) => r.customer ?? '—' },
        { label: 'Veicolo', cell: (r) => r.vehicle ?? '—' },
        { label: 'Generato il', cell: (r) => fmtDate(r.generated_at) },
        { label: 'Firma', cell: (r) => (r.signed_at ? <StatusBadge status="active" label={`Firmato il ${fmtDate(r.signed_at)}`} /> : <StatusBadge status="pending" label="Da firmare" />) },
        { label: 'Totale', cell: (r) => r.total ?? '—', right: true },
    ],
    suppliers: [
        {
            label: 'Fornitore',
            cell: (r) => (
                <>
                    <span className="font-medium">{r.name}</span>
                    {r.archived && <span className="block text-xs text-neutral-500">archiviato</span>}
                </>
            ),
        },
        { label: 'Città', cell: (r) => r.city ?? '—' },
        { label: 'Email', cell: (r) => r.email ?? '—' },
        { label: 'Telefono', cell: (r) => r.phone ?? '—' },
        { label: 'Lavorazioni', cell: (r) => r.works, right: true },
    ],
    works: [
        {
            label: 'Lavorazione',
            cell: (r) => (
                <>
                    <span className="font-medium">{r.description}</span>
                    {r.supplier && <span className="block text-xs text-neutral-500">{r.supplier}</span>}
                </>
            ),
        },
        {
            label: 'Veicolo',
            cell: (r) => (
                <>
                    {r.vehicle}
                    {r.plate && <span className="block text-xs text-neutral-500">{r.plate}</span>}
                </>
            ),
        },
        { label: 'Stato', cell: (r) => <StatusBadge status={String(r.status)} label={String(r.status_label)} /> },
        { label: 'Rilascio previsto', cell: (r) => fmtDate(r.expected) },
        { label: 'Costo', cell: (r) => r.cost ?? '—', right: true },
    ],
    users: [
        {
            label: 'Utente',
            cell: (r) => (
                <>
                    <span className="font-medium">{r.name}</span>
                    <span className="block text-xs text-neutral-500">{r.email}</span>
                </>
            ),
        },
        { label: 'Ruolo', cell: (r) => r.role_label },
        { label: 'Stato', cell: (r) => <StatusBadge status={String(r.status)} label={String(r.status_label)} /> },
        { label: 'Ultimo accesso', cell: (r) => fmtDateTime(r.last_login_at) },
    ],
    audit: [
        { label: 'Quando', cell: (r) => <span className="whitespace-nowrap">{fmtDateTime(r.created_at)}</span> },
        {
            label: 'Azione',
            cell: (r) => (
                <>
                    <span className={cx(!!r.support && 'rounded bg-amber-100 px-1.5 py-0.5 text-amber-950')}>{r.action}</span>
                    {r.subject && <span className="mt-0.5 block text-xs text-neutral-500">{r.subject}</span>}
                </>
            ),
        },
        { label: 'Chi', cell: (r) => r.actor },
        { label: 'IP', cell: (r) => <span className="text-xs text-neutral-500">{r.ip ?? '—'}</span> },
    ],
};

export default function List({ kind, title, page, filters, tenants, statuses }: Props) {
    const [q, setQ] = useState(filters.q);
    const go = (over: Partial<Props['filters']>) => {
        const next = { ...filters, q, ...over };
        router.get(BASE[kind], Object.fromEntries(Object.entries(next).filter(([, v]) => v !== '' && v !== null)), { preserveState: true, preserveScroll: true });
    };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        go({});
    };
    const columns = COLUMNS[kind];

    return (
        <AdminLayout title={title} description={DESCRIPTION[kind]}>
            <Head title={title} />
            <Card>
                <form onSubmit={submit} className="flex flex-wrap items-end gap-3">
                    <label className="min-w-[14rem] flex-1 text-sm">
                        <span className="font-medium">Cerca</span>
                        <input value={q} onChange={(e) => setQ(e.target.value)} placeholder={SEARCH[kind]} className="mt-1 block w-full rounded-md border border-neutral-300 px-3 py-2 text-sm" />
                    </label>
                    <label className="text-sm">
                        <span className="font-medium">Rivenditore</span>
                        <select
                            value={filters.rivenditore}
                            onChange={(e) => go({ rivenditore: e.target.value })}
                            className="mt-1 block rounded-md border border-neutral-300 bg-white px-3 py-2 text-sm"
                        >
                            <option value="">Tutti</option>
                            {tenants.map((t) => (
                                <option key={t.id} value={t.id}>
                                    {t.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    {statuses && (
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
                    )}
                    {kind === 'audit' && (
                        <label className="flex items-center gap-2 pb-2 text-sm">
                            <input type="checkbox" checked={filters.solo === 'assistenza'} onChange={(e) => go({ solo: e.target.checked ? 'assistenza' : '' })} />
                            Solo modalità assistente
                        </label>
                    )}
                    <button type="submit" className="rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">
                        Cerca
                    </button>
                </form>
            </Card>

            <Card title={`${page.total.toLocaleString('it-IT')} risultati`}>
                {page.data.length === 0 ? (
                    <EmptyState>Nessun risultato con questi filtri.</EmptyState>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[48rem] text-sm">
                            <thead>
                                <tr className="border-b border-neutral-200 text-left text-neutral-600">
                                    <th className="py-2 pr-3 font-medium">Rivenditore</th>
                                    {columns.map((c) => (
                                        <th key={c.label} className={cx('py-2 pr-3 font-medium', c.right && 'text-right')}>
                                            {c.label}
                                        </th>
                                    ))}
                                    {kind !== 'audit' && <th className="py-2" />}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-100">
                                {page.data.map((r) => (
                                    <tr key={r.id} className="align-top">
                                        <td className="py-2.5 pr-3 font-medium">
                                            {r.tenant_id ? (
                                                <Link href={`/admin/tenants/${r.tenant_id}`} className="text-brand-800 hover:underline">
                                                    {r.tenant}
                                                </Link>
                                            ) : (
                                                <span className="text-neutral-600">{r.tenant}</span>
                                            )}
                                        </td>
                                        {columns.map((c) => (
                                            <td key={c.label} className={cx('py-2.5 pr-3', c.right && 'text-right whitespace-nowrap tabular-nums')}>
                                                {c.cell(r)}
                                            </td>
                                        ))}
                                        {kind !== 'audit' && (
                                            <td className="py-2.5 text-right">
                                                {r.tenant_id && r.path && (
                                                    <button
                                                        type="button"
                                                        onClick={() => enterAsSupport(Number(r.tenant_id), String(r.path))}
                                                        className="rounded-md border border-amber-400 bg-amber-50 px-2.5 py-1 text-xs font-semibold whitespace-nowrap text-amber-950 hover:bg-amber-100"
                                                        title="Apri nel gestionale del rivenditore in modalità assistente"
                                                    >
                                                        Assisti
                                                    </button>
                                                )}
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {page.last_page > 1 && (
                    <nav className="mt-4 flex items-center justify-between text-sm" aria-label="Pagine">
                        <button
                            type="button"
                            disabled={!page.prev_page_url}
                            onClick={() => page.prev_page_url && router.get(page.prev_page_url)}
                            className="rounded border border-neutral-300 px-3 py-1.5 disabled:opacity-40"
                        >
                            ← Precedenti
                        </button>
                        <span>
                            Pagina {page.current_page} di {page.last_page}
                        </span>
                        <button
                            type="button"
                            disabled={!page.next_page_url}
                            onClick={() => page.next_page_url && router.get(page.next_page_url)}
                            className="rounded border border-neutral-300 px-3 py-1.5 disabled:opacity-40"
                        >
                            Successivi →
                        </button>
                    </nav>
                )}
            </Card>
        </AdminLayout>
    );
}
