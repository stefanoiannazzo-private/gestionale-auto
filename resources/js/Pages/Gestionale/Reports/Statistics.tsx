import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { ColumnChart, PieChart } from '../../../Components/charts';
import { Kpi, PERIODS, ReportTabs, euro, euroAxis, pct } from '../../../Components/reports';
import { Button, Card, EmptyState, formatDate } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../../types';

type Month = {
    key: string;
    label: string;
    count: number;
    income: number;
    vehicle_costs: number;
    net: number;
};
type Stats = {
    count: number;
    count_cars: number;
    count_motorcycles: number;
    income: number;
    avg_price: number | null;
    min_price: number | null;
    max_price: number | null;
    net: number;
    avg_net: number | null;
    margin_pct: number | null;
    avg_days: number | null;
    split: { purchase: number; works: number; margin: number } | null;
    months: Month[];
    bands: Array<{ label: string; count: number }>;
    makes: Array<{
        make: string;
        count: number;
        avg_price: number;
        margin_pct: number | null;
    }>;
};
type SaleRow = {
    id: number;
    missing_purchase: boolean;
    date: string;
    customer: { id: number; name: string };
    vehicle: { id: number; title: string; plate: string | null };
    income: number;
    vehicle_costs: number;
    net: number;
};
type Filters = {
    periodo: string;
    dal: string;
    al: string;
    tipo: string;
    prezzo_da: string;
    prezzo_a: string;
};

const input = 'mt-1 rounded-md border border-neutral-300 px-3 py-2 text-sm';

export default function Statistics({ filters, stats, sales }: { filters: Filters; stats: Stats; sales: SaleRow[] }) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const [f, setF] = useState(filters);
    const set = (k: keyof Filters, v: string) => setF((o) => ({ ...o, [k]: v }));

    function submit(e: FormEvent) {
        e.preventDefault();
        const q: Record<string, string> = { periodo: f.periodo };
        if (f.periodo === 'personalizzato') Object.assign(q, { dal: f.dal, al: f.al });
        if (f.tipo) q.tipo = f.tipo;
        if (f.prezzo_da) q.prezzo_da = f.prezzo_da;
        if (f.prezzo_a) q.prezzo_a = f.prezzo_a;
        router.get(`${gestionalePath}/statistiche`, q, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    const split = stats.split;
    const splitTotal = split ? split.purchase + split.works + split.margin : 0;
    const share = (v: number) => (splitTotal > 0 ? `${Math.round((v / splitTotal) * 100)}%` : '');

    return (
        <GestionaleLayout title="Statistiche e bilancio">
            <Head title="Statistiche" />
            <ReportTabs active="statistiche" />

            <Card>
                <form onSubmit={submit} className="flex flex-wrap items-end gap-3" aria-label="Filtri">
                    <label className="text-sm font-medium">
                        Periodo
                        <select value={f.periodo} onChange={(e) => set('periodo', e.target.value)} className={`${input} block`}>
                            {PERIODS.map((p) => (
                                <option key={p.value} value={p.value}>
                                    {p.label}
                                </option>
                            ))}
                        </select>
                    </label>
                    {f.periodo === 'personalizzato' && (
                        <>
                            <label className="text-sm font-medium">
                                Dal
                                <input type="date" value={f.dal} onChange={(e) => set('dal', e.target.value)} className={`${input} block`} />
                            </label>
                            <label className="text-sm font-medium">
                                Al
                                <input type="date" value={f.al} onChange={(e) => set('al', e.target.value)} className={`${input} block`} />
                            </label>
                        </>
                    )}
                    <label className="text-sm font-medium">
                        Tipo
                        <select value={f.tipo} onChange={(e) => set('tipo', e.target.value)} className={`${input} block`}>
                            <option value="">Auto e moto</option>
                            <option value="car">Solo auto</option>
                            <option value="motorcycle">Solo moto</option>
                        </select>
                    </label>
                    <label className="text-sm font-medium">
                        Prezzo da (€)
                        <input inputMode="decimal" value={f.prezzo_da} onChange={(e) => set('prezzo_da', e.target.value)} placeholder="min" className={`${input} block w-28`} />
                    </label>
                    <label className="text-sm font-medium">
                        Prezzo a (€)
                        <input inputMode="decimal" value={f.prezzo_a} onChange={(e) => set('prezzo_a', e.target.value)} placeholder="max" className={`${input} block w-28`} />
                    </label>
                    <Button type="submit">Applica</Button>
                </form>
                <p className="mt-2 text-xs text-neutral-500">
                    Periodo {formatDate(filters.dal)} – {formatDate(filters.al)}. Con «Prezzo a» vedi tutte le vendite entro quella cifra. Contano le vendite confermate; il prezzo include la
                    consulenza.
                </p>
            </Card>

            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <Kpi label="Veicoli venduti" value={stats.count} note={`${stats.count_cars} auto · ${stats.count_motorcycles} moto`} />
                <Kpi label="Incasso vendite" value={euro(stats.income)} note="prezzo + consulenza" />
                <Kpi label="Prezzo medio di vendita" value={euro(stats.avg_price)} note={stats.count ? `min ${euro(stats.min_price)} · max ${euro(stats.max_price)}` : undefined} />
                <Kpi label="Margine medio" value={pct(stats.margin_pct)} note={stats.avg_net !== null ? `${euro(stats.avg_net)} a veicolo` : undefined} tone={stats.net < 0 ? 'neg' : undefined} />
                <Kpi label="Giorni medi in stock" value={stats.avg_days ?? '—'} note="dall'acquisto alla vendita" />
            </div>

            {stats.count === 0 ? (
                <Card>
                    <EmptyState>Nessuna vendita confermata con questi filtri.</EmptyState>
                </Card>
            ) : (
                <>
                    <Card title="Incassi e costi dei veicoli venduti, per mese">
                        <ColumnChart
                            label="Incassi e costi dei veicoli venduti per mese"
                            categories={stats.months.map((m) => m.label)}
                            series={[
                                {
                                    name: 'Incasso vendite',
                                    values: stats.months.map((m) => m.income),
                                },
                                {
                                    name: 'Costi dei veicoli venduti (acquisto + lavorazioni e spese)',
                                    values: stats.months.map((m) => m.vehicle_costs),
                                },
                            ]}
                            format={(v) => euro(v)}
                            axisFormat={euroAxis}
                        />
                    </Card>

                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card title="Margine medio in percentuale">
                            {split && (
                                <PieChart
                                    label="Come si divide in media il prezzo di vendita"
                                    slices={[
                                        {
                                            name: 'Acquisto',
                                            value: split.purchase,
                                            detail: `${euro(split.purchase)} · ${share(split.purchase)}`,
                                        },
                                        {
                                            name: 'Lavorazioni e spese',
                                            value: split.works,
                                            detail: `${euro(split.works)} · ${share(split.works)}`,
                                        },
                                        {
                                            name: 'Margine',
                                            value: split.margin,
                                            detail: `${euro(split.margin)} · ${share(split.margin)}`,
                                        },
                                    ]}
                                />
                            )}
                            <p className="mt-3 text-xs text-neutral-500">Come si divide in media il prezzo incassato per un veicolo. Margine = incasso − acquisto − costi effettivi (IVA inclusa).</p>
                        </Card>
                        <Card title="Vendite per fascia di prezzo">
                            <ColumnChart
                                label="Numero di vendite per fascia di prezzo"
                                categories={stats.bands.map((b) => b.label)}
                                series={[
                                    {
                                        name: 'Veicoli venduti',
                                        values: stats.bands.map((b) => b.count),
                                    },
                                ]}
                                format={(v) => `${v} ${v === 1 ? 'veicolo' : 'veicoli'}`}
                                axisFormat={(v) => (Number.isInteger(v) ? String(v) : '')}
                                height={300}
                                width={460}
                            />
                        </Card>
                    </div>

                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card title="Dati mese per mese">
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-neutral-200 text-left text-neutral-600">
                                            <th className="py-2 pr-2 font-medium">Mese</th>
                                            <th className="py-2 pr-2 text-right font-medium">Venduti</th>
                                            <th className="py-2 pr-2 text-right font-medium">Incasso</th>
                                            <th className="py-2 pr-2 text-right font-medium">Costi veicoli</th>
                                            <th className="py-2 pr-2 text-right font-medium">Margine</th>
                                            <th className="py-2 text-right font-medium">%</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-neutral-100">
                                        {stats.months.map((m) => (
                                            <tr key={m.key}>
                                                <td className="py-1.5 pr-2">{m.label}</td>
                                                <td className="py-1.5 pr-2 text-right">{m.count}</td>
                                                <td className="py-1.5 pr-2 text-right">{m.count ? euro(m.income) : '—'}</td>
                                                <td className="py-1.5 pr-2 text-right">{m.count ? euro(m.vehicle_costs) : '—'}</td>
                                                <td className="py-1.5 pr-2 text-right">{m.count ? euro(m.net) : '—'}</td>
                                                <td className="py-1.5 text-right">{m.count && m.income ? pct((m.net / m.income) * 100) : '—'}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </Card>
                        <Card title="Marche più vendute">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b border-neutral-200 text-left text-neutral-600">
                                        <th className="py-2 pr-2 font-medium">Marca</th>
                                        <th className="py-2 pr-2 text-right font-medium">Venduti</th>
                                        <th className="py-2 pr-2 text-right font-medium">Prezzo medio</th>
                                        <th className="py-2 text-right font-medium">Margine</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-neutral-100">
                                    {stats.makes.map((m) => (
                                        <tr key={m.make}>
                                            <td className="py-1.5 pr-2">{m.make}</td>
                                            <td className="py-1.5 pr-2 text-right">{m.count}</td>
                                            <td className="py-1.5 pr-2 text-right">{euro(m.avg_price)}</td>
                                            <td className="py-1.5 text-right">{pct(m.margin_pct)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </Card>
                    </div>

                    <Card title={`Vendite del periodo (${sales.length})`}>
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[40rem] text-sm">
                                <thead>
                                    <tr className="border-b border-neutral-200 text-left text-neutral-600">
                                        <th className="py-2 pr-3 font-medium">Data</th>
                                        <th className="py-2 pr-3 font-medium">Veicolo</th>
                                        <th className="py-2 pr-3 font-medium">Cliente</th>
                                        <th className="py-2 pr-3 text-right font-medium">Incasso</th>
                                        <th className="py-2 pr-3 text-right font-medium">Costi veicolo</th>
                                        <th className="py-2 text-right font-medium">Margine</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-neutral-100">
                                    {sales.map((s) => (
                                        <tr key={s.id}>
                                            <td className="py-2 pr-3 whitespace-nowrap">{formatDate(s.date)}</td>
                                            <td className="py-2 pr-3">
                                                <Link href={`${gestionalePath}/veicoli/${s.vehicle.id}`} className="text-brand-800 hover:underline">
                                                    {s.vehicle.title}
                                                </Link>
                                                {s.vehicle.plate && <span className="text-neutral-600"> · {s.vehicle.plate}</span>}
                                            </td>
                                            <td className="py-2 pr-3">
                                                <Link href={`${gestionalePath}/clienti/${s.customer.id}`} className="hover:underline">
                                                    {s.customer.name}
                                                </Link>
                                            </td>
                                            <td className="py-2 pr-3 text-right whitespace-nowrap">{euro(s.income, 2)}</td>
                                            <td className="py-2 pr-3 text-right">
                                                {euro(s.vehicle_costs, 2)}
                                                {s.missing_purchase && <span className="block text-xs text-amber-800">prezzo d'acquisto non inserito</span>}
                                            </td>
                                            <td className={`py-2 text-right font-semibold whitespace-nowrap ${s.net < 0 ? 'text-red-700' : ''}`}>{euro(s.net, 2)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                </>
            )}
        </GestionaleLayout>
    );
}
