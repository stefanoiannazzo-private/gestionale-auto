import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Card, StatusBadge, cx, formatDateTime } from '../../Components/ui';
import GestionaleLayout from '../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../types';

type Props = {
    stock: { for_sale: number; negotiating: number; drafts: number; sold_month: number; on_site: number } | null;
    oldest: Array<{ id: number; title: string; days: number; status: string; status_label: string }> | null;
    overdue: { count: number; items: Array<{ id: number; description: string; supplier: string | null; vehicle_id: number; vehicle: string | null; days_late: number }> } | null;
    appointmentsToConfirm: number | null;
    inquiries: { new: number; items: Array<{ id: number; name: string; vehicle: string | null; status: string; created_at: string | null }> } | null;
    publicationIssues: {
        count: number;
        items: Array<{ id: number; vehicle_id: number; vehicle: string | null; channel: string; state: string; state_label: string; error: string | null }>;
    } | null;
    imports: number | null;
    draftSales: number | null;
    economics: {
        stock_cost: string;
        stock_count: number;
        missing_purchase: number;
        month_revenue: string;
        month_difference: string | null;
        month_difference_negative: boolean;
        month_sales: number;
    } | null;
};

function Stat({ label, value, href, tone = 'neutral', hint }: { label: string; value: ReactNode; href?: string; tone?: 'neutral' | 'green' | 'amber' | 'red'; hint?: ReactNode }) {
    const body = (
        <>
            <p className="text-sm text-neutral-600">{label}</p>
            <p
                className={cx(
                    'mt-1 text-3xl font-bold tabular-nums',
                    tone === 'green' && 'text-green-800',
                    tone === 'amber' && 'text-amber-800',
                    tone === 'red' && 'text-red-700',
                )}
            >
                {value}
            </p>
            {hint && <p className="mt-1 text-xs text-neutral-500">{hint}</p>}
        </>
    );
    const cls = 'block rounded-lg border border-neutral-200 bg-white p-4 shadow-sm';
    return href ? (
        <Link href={href} className={cx(cls, 'hover:border-brand-300 hover:bg-brand-50/40')}>
            {body}
        </Link>
    ) : (
        <div className={cls}>{body}</div>
    );
}

function Empty({ children }: { children: ReactNode }) {
    return <p className="py-2 text-sm text-neutral-500">{children}</p>;
}

function More({ href, children }: { href: string; children: ReactNode }) {
    return (
        <Link href={href} className="text-sm font-medium text-brand-800 hover:underline">
            {children}
        </Link>
    );
}

export default function Dashboard({ stock, oldest, overdue, appointmentsToConfirm, inquiries, publicationIssues, imports, draftSales, economics }: Props) {
    const { auth, gestionalePath: g } = usePage<SharedProps>().props;
    const todo: Array<{ label: string; href: string }> = [];
    if (appointmentsToConfirm)
        todo.push({
            label: `${appointmentsToConfirm} ${appointmentsToConfirm === 1 ? 'appuntamento da confermare' : 'appuntamenti da confermare'}`,
            href: `${g}/agenda?vista=da-confermare`,
        });
    if (inquiries && inquiries.new > 0) todo.push({ label: `${inquiries.new} ${inquiries.new === 1 ? 'richiesta dal sito da gestire' : 'richieste dal sito da gestire'}`, href: `${g}/richieste?stato=new` });
    if (overdue && overdue.count > 0) todo.push({ label: `${overdue.count} ${overdue.count === 1 ? 'lavorazione in ritardo' : 'lavorazioni in ritardo'}`, href: `${g}/lavorazioni?in_ritardo=1` });
    if (publicationIssues && publicationIssues.count > 0)
        todo.push({ label: `${publicationIssues.count} ${publicationIssues.count === 1 ? 'pubblicazione con problemi' : 'pubblicazioni con problemi'}`, href: `${g}/pubblicazioni?stato=error` });
    if (imports) todo.push({ label: `${imports} ${imports === 1 ? 'documento importato da revisionare' : 'documenti importati da revisionare'}`, href: `${g}/importazioni` });
    if (draftSales) todo.push({ label: `${draftSales} ${draftSales === 1 ? 'pratica di vendita in bozza' : 'pratiche di vendita in bozza'}`, href: `${g}/pratiche?stato=draft` });

    return (
        <GestionaleLayout title="Bacheca">
            <Head title="Bacheca" />
            <div className="space-y-6">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <p className="text-neutral-700">
                        Ciao <strong>{auth?.name}</strong>, ecco la situazione di oggi.
                    </p>
                    {todo.length === 0 && <p className="rounded-full bg-green-50 px-3 py-1 text-sm font-medium text-green-800 ring-1 ring-green-200">Nessuna attività in sospeso</p>}
                </div>

                {todo.length > 0 && (
                    <section aria-labelledby="todo-title" className="rounded-lg border border-amber-200 bg-amber-50 p-4">
                        <h2 id="todo-title" className="text-sm font-semibold text-amber-950">
                            Da fare
                        </h2>
                        <ul className="mt-2 flex flex-wrap gap-2">
                            {todo.map((t) => (
                                <li key={t.href}>
                                    <Link href={t.href} className="inline-flex rounded-full bg-white px-3 py-1 text-sm font-medium text-amber-950 ring-1 ring-amber-300 hover:bg-amber-100">
                                        {t.label} →
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {stock && (
                    <div className="grid grid-cols-2 gap-3 lg:grid-cols-5">
                        <Stat label="In vendita" value={stock.for_sale} href={`${g}/veicoli?stato=for_sale`} tone="green" />
                        <Stat label="In trattativa" value={stock.negotiating} href={`${g}/veicoli?stato=negotiating`} tone="amber" />
                        <Stat label="Venduti questo mese" value={stock.sold_month} href={`${g}/pratiche?stato=confirmed`} />
                        <Stat label="Online sul sito" value={stock.on_site} href={`${g}/pubblicazioni?canale=site&stato=published`} />
                        <Stat label="Schede in bozza" value={stock.drafts} href={`${g}/veicoli?scheda=draft`} hint="Da completare prima di pubblicare" />
                    </div>
                )}

                {economics && (
                    <Card title="Dati economici">
                        <dl className="grid gap-4 sm:grid-cols-3">
                            <div>
                                <dt className="text-sm text-neutral-600">Costo dei veicoli in magazzino</dt>
                                <dd className="mt-1 text-2xl font-bold tabular-nums">{economics.stock_cost}</dd>
                                <dd className="text-xs text-neutral-500">
                                    Acquisto + costi consuntivi di {economics.stock_count} veicoli
                                    {economics.missing_purchase > 0 && <span className="text-amber-800"> · {economics.missing_purchase} senza prezzo d&apos;acquisto</span>}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-sm text-neutral-600">Vendite confermate questo mese</dt>
                                <dd className="mt-1 text-2xl font-bold tabular-nums">{economics.month_revenue}</dd>
                                <dd className="text-xs text-neutral-500">{economics.month_sales} {economics.month_sales === 1 ? 'pratica' : 'pratiche'}</dd>
                            </div>
                            <div>
                                <dt className="text-sm text-neutral-600">Differenza gestionale lorda del mese</dt>
                                <dd className={cx('mt-1 text-2xl font-bold tabular-nums', economics.month_difference_negative && 'text-red-700')}>{economics.month_difference ?? '—'}</dd>
                                <dd className="text-xs text-neutral-500">Prezzo di vendita − acquisto − costi consuntivi (IVA inclusa)</dd>
                            </div>
                        </dl>
                    </Card>
                )}

                <div className="grid gap-6 lg:grid-cols-2 [&>*]:min-w-0">
                    {inquiries && (
                        <Card title="Richieste recenti dal sito" actions={<More href={`${g}/richieste`}>Tutte</More>}>
                            {inquiries.items.length === 0 ? (
                                <Empty>Nessuna richiesta ricevuta.</Empty>
                            ) : (
                                <ul className="divide-y divide-neutral-100">
                                    {inquiries.items.map((i) => (
                                        <li key={i.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                                            <div className="min-w-0">
                                                <p className="truncate font-medium">{i.name}</p>
                                                <p className="truncate text-xs text-neutral-500">
                                                    {i.vehicle ?? 'Richiesta generica'} · {formatDateTime(i.created_at)}
                                                </p>
                                            </div>
                                            <StatusBadge status={i.status === 'new' ? 'pending' : 'disabled'} label={i.status === 'new' ? 'Da gestire' : 'Gestita'} />
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    )}

                    {overdue && (
                        <Card title="Lavorazioni in ritardo" actions={<More href={`${g}/lavorazioni?in_ritardo=1`}>Tutte</More>}>
                            {overdue.items.length === 0 ? (
                                <Empty>Nessuna lavorazione in ritardo.</Empty>
                            ) : (
                                <ul className="divide-y divide-neutral-100">
                                    {overdue.items.map((w) => (
                                        <li key={w.id} className="py-2 text-sm">
                                            <Link href={`${g}/veicoli/${w.vehicle_id}#costi`} className="flex items-center justify-between gap-3 hover:underline">
                                                <span className="min-w-0">
                                                    <span className="block truncate font-medium">{w.description}</span>
                                                    <span className="block truncate text-xs text-neutral-500">
                                                        {w.vehicle} · {w.supplier}
                                                    </span>
                                                </span>
                                                <span className="shrink-0 font-semibold text-red-700">
                                                    {w.days_late} {w.days_late === 1 ? 'giorno' : 'giorni'}
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    )}

                    {publicationIssues && (
                        <Card title="Problemi di sincronizzazione" actions={<More href={`${g}/pubblicazioni`}>Pubblicazioni</More>}>
                            {publicationIssues.items.length === 0 ? (
                                <Empty>Tutti i canali sono allineati.</Empty>
                            ) : (
                                <ul className="divide-y divide-neutral-100">
                                    {publicationIssues.items.map((p) => (
                                        <li key={p.id} className="py-2 text-sm">
                                            <Link href={`${g}/veicoli/${p.vehicle_id}#canali`} className="block hover:underline">
                                                <span className="flex items-center justify-between gap-3">
                                                    <span className="truncate font-medium">{p.vehicle}</span>
                                                    <span className={cx('shrink-0 text-xs font-semibold', p.state === 'error' ? 'text-red-700' : 'text-amber-800')}>
                                                        {p.channel} · {p.state_label}
                                                    </span>
                                                </span>
                                                {p.error && <span className="block truncate text-xs text-neutral-500">{p.error}</span>}
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    )}

                    {oldest && (
                        <Card title="Da più tempo in stock" actions={<More href={`${g}/veicoli`}>Veicoli</More>}>
                            {oldest.length === 0 ? (
                                <Empty>Nessun veicolo disponibile.</Empty>
                            ) : (
                                <ul className="divide-y divide-neutral-100">
                                    {oldest.map((v) => (
                                        <li key={v.id} className="py-2 text-sm">
                                            <Link href={`${g}/veicoli/${v.id}`} className="flex items-center justify-between gap-3 hover:underline">
                                                <span className="truncate font-medium">{v.title}</span>
                                                <span className="flex shrink-0 items-center gap-2">
                                                    <StatusBadge status={v.status} label={v.status_label} />
                                                    <span className={cx('w-16 text-right tabular-nums', v.days > 90 && 'font-semibold text-amber-800')}>{v.days} gg</span>
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    )}
                </div>
            </div>
        </GestionaleLayout>
    );
}
