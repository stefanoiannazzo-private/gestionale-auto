import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, Card, EmptyState, Pagination, StatusBadge, cx, formatDateTime } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { Paginated, SharedProps } from '../../../types';

type Row = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    message: string | null;
    vehicle_title: string | null;
    vehicle_id: number | null;
    status: 'new' | 'handled';
    notification: string;
    notification_failed: boolean;
    created_at: string | null;
    handled_at: string | null;
    handled_by: string | null;
};
type Props = { inquiries: Paginated<Row>; filters: { stato: string | null }; newCount: number };

const TABS = [
    { value: '', label: 'Tutte' },
    { value: 'new', label: 'Da gestire' },
    { value: 'handled', label: 'Gestite' },
];

export default function Index({ inquiries, filters, newCount }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/richieste`;
    const mark = (r: Row, reopen: boolean) => router.post(`${base}/${r.id}/gestita`, reopen ? { reopen: 1 } : {}, { preserveScroll: true });

    return (
        <GestionaleLayout title="Richieste dal sito">
            <Head title="Richieste dal sito" />
            <div className="space-y-4">
                <p className="text-sm text-neutral-600">
                    Le richieste inviate dal modulo del sito. Ogni richiesta viene salvata qui anche se l&apos;email di avviso non parte.
                    {newCount > 0 && (
                        <>
                            {' '}
                            <strong>{newCount}</strong> da gestire.
                        </>
                    )}
                </p>
                <div role="tablist" aria-label="Filtra richieste" className="flex gap-1">
                    {TABS.map((t) => (
                        <button
                            key={t.value}
                            role="tab"
                            aria-selected={(filters.stato ?? '') === t.value}
                            onClick={() => router.get(base, { stato: t.value || undefined }, { preserveState: true, replace: true })}
                            className={cx(
                                'rounded-md px-3 py-1.5 text-sm font-medium',
                                (filters.stato ?? '') === t.value ? 'bg-brand-700 text-white' : 'bg-white text-neutral-700 ring-1 ring-neutral-300 hover:bg-neutral-50',
                            )}
                        >
                            {t.label}
                        </button>
                    ))}
                </div>
                <Card>
                    {inquiries.data.length === 0 ? (
                        <EmptyState>Nessuna richiesta.</EmptyState>
                    ) : (
                        <ul className="divide-y divide-neutral-100">
                            {inquiries.data.map((r) => (
                                <li key={r.id} className={cx('py-4', r.status === 'new' && 'border-l-4 border-brand-600 pl-3')}>
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0 space-y-1">
                                            <p className="font-semibold">
                                                {r.name}
                                                <span className="ml-2 align-middle">
                                                    <StatusBadge status={r.status === 'new' ? 'pending' : 'disabled'} label={r.status === 'new' ? 'Da gestire' : 'Gestita'} />
                                                </span>
                                            </p>
                                            <p className="text-sm text-neutral-700">
                                                {r.email && (
                                                    <a href={`mailto:${r.email}`} className="text-brand-800 underline">
                                                        {r.email}
                                                    </a>
                                                )}
                                                {r.email && r.phone && ' · '}
                                                {r.phone && (
                                                    <a href={`tel:${r.phone.replace(/[^0-9+]/g, '')}`} className="text-brand-800 underline">
                                                        {r.phone}
                                                    </a>
                                                )}
                                            </p>
                                            <p className="text-sm">
                                                {r.vehicle_id ? (
                                                    <Link href={`${gestionalePath}/veicoli/${r.vehicle_id}`} className="font-medium text-brand-800 hover:underline">
                                                        {r.vehicle_title}
                                                    </Link>
                                                ) : (
                                                    <span className="text-neutral-600">Richiesta generica</span>
                                                )}
                                            </p>
                                            {r.message && <p className="max-w-prose whitespace-pre-line text-sm text-neutral-800">{r.message}</p>}
                                            <p className="text-xs text-neutral-500">
                                                Ricevuta il {formatDateTime(r.created_at)} ·{' '}
                                                <span className={cx(r.notification_failed && 'font-medium text-amber-800')}>{r.notification}</span>
                                                {r.status === 'handled' && ` · Gestita da ${r.handled_by ?? '—'} il ${formatDateTime(r.handled_at)}`}
                                            </p>
                                        </div>
                                        {r.status === 'new' ? (
                                            <Button onClick={() => mark(r, false)}>Segna come gestita</Button>
                                        ) : (
                                            <Button variant="secondary" onClick={() => mark(r, true)}>
                                                Riapri
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pagination meta={inquiries} />
                </Card>
            </div>
        </GestionaleLayout>
    );
}
