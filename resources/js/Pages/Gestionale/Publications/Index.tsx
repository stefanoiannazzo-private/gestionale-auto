import { Head, Link, router, usePage } from '@inertiajs/react';
import { Card, EmptyState, Pagination, StatusBadge, cx, formatDate } from '../../../Components/ui';
import type { PublicationRow } from '../../../Components/channels';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { Paginated, SharedProps } from '../../../types';

type Row = PublicationRow & { channel: string; channel_name: string; vehicle: { id: number; title: string; plate: string | null } };
type ChannelInfo = { key: string; name: string; status: string; note: string; published: number; errors: number };
type Props = {
    publications: Paginated<Row>;
    filters: { stato: string | null; canale: string | null };
    stateOptions: Array<{ value: string; label: string }>;
    channels: ChannelInfo[];
};

export default function Index({ publications, filters, stateOptions, channels }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/pubblicazioni`;
    const apply = (next: Partial<Props['filters']>) => {
        const f = { ...filters, ...next };
        router.get(base, { stato: f.stato || undefined, canale: f.canale || undefined }, { preserveState: true, replace: true });
    };

    return (
        <GestionaleLayout title="Pubblicazioni">
            <Head title="Pubblicazioni" />
            <div className="space-y-6">
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {channels.map((c) => (
                        <div key={c.key} className={cx('rounded-lg border p-4', c.status === 'not_configured' ? 'border-dashed border-neutral-300 bg-neutral-50' : 'border-neutral-200 bg-white')}>
                            <p className="font-semibold">
                                {c.name}
                                {c.status === 'simulator' && <span className="ml-2 rounded bg-violet-100 px-1.5 py-0.5 text-[11px] font-medium text-violet-800">SIMULATORE</span>}
                            </p>
                            {c.status === 'not_configured' ? (
                                <p className="mt-1 text-xs text-neutral-600">Non configurato. {c.note}</p>
                            ) : (
                                <p className="mt-1 text-sm">
                                    <strong>{c.published}</strong> pubblicati
                                    {c.errors > 0 && <span className="ml-2 font-semibold text-red-700">{c.errors} in errore</span>}
                                </p>
                            )}
                        </div>
                    ))}
                </div>

                <Card
                    title="Stato per veicolo e canale"
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <select
                                aria-label="Filtra per canale"
                                value={filters.canale ?? ''}
                                onChange={(e) => apply({ canale: e.target.value })}
                                className="rounded-md border border-neutral-300 px-2 py-1 text-sm"
                            >
                                <option value="">Tutti i canali</option>
                                {channels
                                    .filter((c) => c.status !== 'not_configured')
                                    .map((c) => (
                                        <option key={c.key} value={c.key}>
                                            {c.name}
                                        </option>
                                    ))}
                            </select>
                            <select
                                aria-label="Filtra per stato"
                                value={filters.stato ?? ''}
                                onChange={(e) => apply({ stato: e.target.value })}
                                className="rounded-md border border-neutral-300 px-2 py-1 text-sm"
                            >
                                <option value="">Tutti gli stati</option>
                                {stateOptions.map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    }
                >
                    {publications.data.length === 0 ? (
                        <EmptyState>Nessuna pubblicazione. Si pubblica dalla scheda del veicolo, sezione Canali.</EmptyState>
                    ) : (
                        <ul className="divide-y divide-neutral-100">
                            {publications.data.map((p) => (
                                <li key={p.id}>
                                    <Link href={`${gestionalePath}/veicoli/${p.vehicle.id}#canali`} className="flex flex-wrap items-center justify-between gap-3 py-3 hover:bg-neutral-50">
                                        <div className="min-w-0">
                                            <p className="font-medium text-brand-800">
                                                {p.vehicle.title}
                                                {p.vehicle.plate ? ` · ${p.vehicle.plate}` : ''}
                                            </p>
                                            <p className="text-xs text-neutral-600">
                                                {p.channel_name} · {p.effective_price ?? '—'} {p.price_mode === 'override' ? '(specifico)' : '(base)'}
                                                {p.first_published_at ? ` · prima pubblicazione ${formatDate(p.first_published_at)}` : ''}
                                                {!p.wants_published && p.withdrawn_reason ? ` · ${p.withdrawn_reason}` : ''}
                                            </p>
                                            {p.last_error && <p className="text-xs text-red-700">{p.last_error}</p>}
                                        </div>
                                        <StatusBadge status={`pub_${p.state}`} label={p.state === 'published' && !p.in_sync ? 'Aggiornamento in corso' : p.state_label} />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pagination meta={publications} />
                </Card>
            </div>
        </GestionaleLayout>
    );
}
