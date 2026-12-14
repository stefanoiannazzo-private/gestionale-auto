import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ColumnChart, PieChart } from '../../../Components/charts';
import { Kpi, PERIODS, euro, euroAxis, pct } from '../../../Components/reports';
import { Button, Card, EmptyState, formatDate } from '../../../Components/ui';
import AdminLayout from '../../../Layouts/AdminLayout';

type Group = { count: number; avg_price: number | null; margin_pct: number | null; avg_days: number | null };
type Month = { key: string; label: string; count: number; inserted: number; income: number; vehicle_costs: number; net: number };
type Band = { label: string; count: number };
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
    bands: Band[];
    inserted: number;
    inserted_cars: number;
    inserted_motorcycles: number;
    avg_purchase_inserted: number | null;
    sell_through: number | null;
    avg_purchase: number | null;
    avg_works: number | null;
    avg_vehicle_costs: number | null;
    missing_purchase: number;
    loss_count: number;
    avg_discount_pct: number | null;
    avg_km: number | null;
    avg_age_years: number | null;
    stock: { count: number; value: number; avg_price: number | null; avg_days: number | null; over_90: number };
    inquiries: number;
    speed: Band[];
    ages: Band[];
    fuels: Array<{ label: string; count: number; avg_price: number }>;
    makes: Array<Group & { make: string; in_stock: number }>;
    models: Array<Group & { name: string }>;
    tenants: Array<Group & { id: number; name: string; inserted: number; income: number; net: number; avg_net: number | null; in_stock: number; stock_value: number }>;
};
type Filters = { periodo: string; dal: string; al: string; rivenditore: string; tipo: string };

const input = 'mt-1 rounded-md border border-neutral-300 px-3 py-2 text-sm';
const num = (v: number | null | undefined) => (v === null || v === undefined ? '—' : v.toLocaleString('it-IT'));
const days = (v: number | null) => (v === null ? '—' : `${v} ${v === 1 ? 'giorno' : 'giorni'}`);
const vehicles = (v: number) => `${v} ${v === 1 ? 'veicolo' : 'veicoli'}`;
const intAxis = (v: number) => (Number.isInteger(v) ? String(v) : '');

function Th({ children, right }: { children?: ReactNode; right?: boolean }) {
    return <th className={`py-2 pr-3 font-medium ${right ? 'text-right' : ''}`}>{children}</th>;
}

function Td({ children, right, strong }: { children: ReactNode; right?: boolean; strong?: boolean }) {
    return <td className={`py-1.5 pr-3 ${right ? 'text-right tabular-nums whitespace-nowrap' : ''} ${strong ? 'font-semibold' : ''}`}>{children}</td>;
}

/** Il riassunto in parole: le cose da sapere a colpo d'occhio. */
function Summary({ s, who }: { s: Stats; who: string }) {
    const lines: ReactNode[] = [];
    lines.push(
        <>
            {who} {s.inserted === 1 ? 'è entrato' : 'sono entrati'} <b>{vehicles(s.inserted)}</b> e {s.count === 1 ? 'è stato venduto' : 'ne sono stati venduti'} <b>{s.count}</b>
            {s.sell_through !== null && <> (rapporto venduti/entrati {pct(s.sell_through)})</>}.
        </>,
    );
    if (s.count > 0) {
        lines.push(
            <>
                Il prezzo medio di vendita è <b>{euro(s.avg_price)}</b>; in media un veicolo costa <b>{euro(s.avg_vehicle_costs)}</b> tra acquisto ({euro(s.avg_purchase)}) e lavorazioni e spese (
                {euro(s.avg_works)}) e lascia un margine di <b>{euro(s.avg_net)}</b>, cioè il <b>{pct(s.margin_pct)}</b> dell'incasso.
            </>,
        );
        if (s.avg_days !== null)
            lines.push(
                <>
                    Per vendere un veicolo servono in media <b>{days(s.avg_days)}</b> dall'acquisto.
                </>,
            );
        if (s.makes[0]) {
            lines.push(
                <>
                    La marca più venduta è <b>{s.makes[0].make}</b> ({vehicles(s.makes[0].count)})
                    {s.models[0] && (
                        <>
                            , il modello più venduto è <b>{s.models[0].name}</b> ({vehicles(s.models[0].count)})
                        </>
                    )}
                    .
                </>,
            );
        }
        if (s.avg_discount_pct !== null) {
            lines.push(
                s.avg_discount_pct >= 0 ? (
                    <>
                        Rispetto al prezzo esposto in scheda si vende in media con uno sconto del <b>{pct(s.avg_discount_pct)}</b>.
                    </>
                ) : (
                    <>In media si vende sopra il prezzo esposto in scheda ({pct(-s.avg_discount_pct)} in più).</>
                ),
            );
        }
        if (s.loss_count > 0) lines.push(<>{s.loss_count === 1 ? '1 veicolo è stato venduto' : `${s.loss_count} veicoli sono stati venduti`} in perdita.</>);
    }
    lines.push(
        <>
            Oggi in vendita ci sono <b>{vehicles(s.stock.count)}</b>
            {s.stock.count > 0 && (
                <>
                    {' '}
                    per un valore di <b>{euro(s.stock.value)}</b>, fermi in media da {days(s.stock.avg_days)}
                    {s.stock.over_90 > 0 && <> ({s.stock.over_90} da oltre 90 giorni)</>}
                </>
            )}
            .
        </>,
    );
    return (
        <ul className="list-disc space-y-1.5 pl-5 text-sm leading-relaxed text-neutral-800">
            {lines.map((l, i) => (
                <li key={i}>{l}</li>
            ))}
        </ul>
    );
}

export default function Statistics({ filters, tenants, stats }: { filters: Filters; tenants: Array<{ id: number; name: string }>; stats: Stats }) {
    const [f, setF] = useState(filters);
    const set = (k: keyof Filters, v: string) => setF((o) => ({ ...o, [k]: v }));
    const tenantName = tenants.find((t) => String(t.id) === filters.rivenditore)?.name;

    function submit(e: FormEvent) {
        e.preventDefault();
        const q: Record<string, string> = { periodo: f.periodo };
        if (f.periodo === 'personalizzato') Object.assign(q, { dal: f.dal, al: f.al });
        if (f.rivenditore) q.rivenditore = f.rivenditore;
        if (f.tipo) q.tipo = f.tipo;
        router.get('/admin/statistiche', q, { preserveState: true, preserveScroll: true, replace: true });
    }

    const s = stats;
    const split = s.split;
    const splitTotal = split ? split.purchase + split.works + split.margin : 0;
    const share = (v: number) => (splitTotal > 0 ? `${Math.round((v / splitTotal) * 100)}%` : '');

    return (
        <AdminLayout title="Statistiche di mercato">
            <Head title="Statistiche" />

            <Card>
                <form onSubmit={submit} className="flex flex-wrap items-end gap-3" aria-label="Filtri">
                    <label className="text-sm font-medium">
                        Rivenditore
                        <select value={f.rivenditore} onChange={(e) => set('rivenditore', e.target.value)} className={`${input} block`}>
                            <option value="">Tutti i rivenditori</option>
                            {tenants.map((t) => (
                                <option key={t.id} value={t.id}>
                                    {t.name}
                                </option>
                            ))}
                        </select>
                    </label>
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
                    <Button type="submit">Applica</Button>
                </form>
                <p className="mt-2 text-xs text-neutral-500">
                    {tenantName ?? 'Tutti i rivenditori'} · periodo {formatDate(filters.dal)} – {formatDate(filters.al)}. Contano le vendite confermate, con gli stessi calcoli di «Statistiche e
                    bilancio» del rivenditore. Margine = incasso − acquisto − lavorazioni e spese (IVA inclusa).
                </p>
            </Card>

            <Card title="In sintesi">
                <Summary s={s} who={tenantName ? `Da ${tenantName} nel periodo` : 'Nel periodo, tra tutti i rivenditori,'} />
                {s.missing_purchase > 0 && (
                    <p className="mt-3 rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-900">
                        {s.missing_purchase === 1 ? '1 vendita non ha' : `${s.missing_purchase} vendite non hanno`} il prezzo d'acquisto inserito: il loro margine risulta più alto del vero.
                    </p>
                )}
            </Card>

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Kpi label="Veicoli inseriti" value={s.inserted} note={`${s.inserted_cars} auto · ${s.inserted_motorcycles} moto`} />
                <Kpi label="Veicoli venduti" value={s.count} note={`${s.count_cars} auto · ${s.count_motorcycles} moto`} />
                <Kpi label="Incasso vendite" value={euro(s.income)} note="prezzo + consulenza" />
                <Kpi label="Margine totale" value={euro(s.net)} note={`${pct(s.margin_pct)} dell'incasso`} tone={s.net < 0 ? 'neg' : undefined} />
                <Kpi label="Prezzo medio di vendita" value={euro(s.avg_price)} note={s.count ? `min ${euro(s.min_price)} · max ${euro(s.max_price)}` : undefined} />
                <Kpi label="Costo medio per veicolo" value={euro(s.avg_vehicle_costs)} note={s.count ? `acquisto ${euro(s.avg_purchase)} · lavori ${euro(s.avg_works)}` : undefined} />
                <Kpi label="Margine medio per veicolo" value={euro(s.avg_net)} note={s.loss_count ? `${s.loss_count} in perdita` : undefined} tone={(s.avg_net ?? 0) < 0 ? 'neg' : undefined} />
                <Kpi label="Tempo medio di vendita" value={days(s.avg_days)} note="dall'acquisto alla vendita" />
                <Kpi label="Sconto medio sul prezzo esposto" value={pct(s.avg_discount_pct)} note="prezzo in scheda → prezzo finale" />
                <Kpi
                    label="Età e km medi dei venduti"
                    value={s.avg_age_years !== null ? `${s.avg_age_years.toLocaleString('it-IT')} anni` : '—'}
                    note={s.avg_km !== null ? `${num(s.avg_km)} km` : undefined}
                />
                <Kpi label="In vendita oggi" value={s.stock.count} note={s.stock.count ? `valore ${euro(s.stock.value)} · ${s.stock.over_90} oltre 90 gg` : undefined} />
                <Kpi label="Richieste dal sito" value={s.inquiries} note="nel periodo" />
            </div>

            <Card title="Veicoli inseriti e venduti, per mese">
                <ColumnChart
                    label="Veicoli inseriti e venduti per mese"
                    categories={s.months.map((m) => m.label)}
                    series={[
                        { name: 'Inseriti', values: s.months.map((m) => m.inserted) },
                        { name: 'Venduti', values: s.months.map((m) => m.count) },
                    ]}
                    format={vehicles}
                    axisFormat={intAxis}
                />
            </Card>

            {s.count === 0 ? (
                <Card>
                    <EmptyState>Nessuna vendita confermata con questi filtri.</EmptyState>
                </Card>
            ) : (
                <>
                    <Card title="Incassi, costi e margine dei veicoli venduti, per mese">
                        <ColumnChart
                            label="Incassi, costi e margine per mese"
                            categories={s.months.map((m) => m.label)}
                            series={[
                                { name: 'Incasso vendite', values: s.months.map((m) => m.income) },
                                { name: 'Costi dei veicoli venduti', values: s.months.map((m) => m.vehicle_costs) },
                                { name: 'Margine', values: s.months.map((m) => Math.max(0, m.net)) },
                            ]}
                            format={(v) => euro(v)}
                            axisFormat={euroAxis}
                        />
                    </Card>

                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card title="Quanto ci vuole a vendere">
                            <ColumnChart
                                label="Veicoli venduti per tempo di vendita"
                                categories={s.speed.map((b) => b.label)}
                                series={[{ name: 'Veicoli venduti', values: s.speed.map((b) => b.count) }]}
                                format={vehicles}
                                axisFormat={intAxis}
                                height={300}
                                width={460}
                            />
                        </Card>
                        <Card title="Vendite per fascia di prezzo">
                            <ColumnChart
                                label="Veicoli venduti per fascia di prezzo"
                                categories={s.bands.map((b) => b.label)}
                                series={[{ name: 'Veicoli venduti', values: s.bands.map((b) => b.count) }]}
                                format={vehicles}
                                axisFormat={intAxis}
                                height={300}
                                width={460}
                            />
                        </Card>
                    </div>

                    <Card title="Veicoli venduti per marca">
                        <ColumnChart
                            label="Veicoli venduti per marca"
                            categories={s.makes.map((m) => m.make)}
                            series={[{ name: 'Veicoli venduti', values: s.makes.map((m) => m.count) }]}
                            format={vehicles}
                            axisFormat={intAxis}
                            height={240}
                        />
                    </Card>

                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card title="Marche più vendute">
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-neutral-200 text-left text-neutral-600">
                                            <Th>Marca</Th>
                                            <Th right>Venduti</Th>
                                            <Th right>Prezzo medio</Th>
                                            <Th right>Margine</Th>
                                            <Th right>Giorni</Th>
                                            <Th right>In vendita</Th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-neutral-100">
                                        {s.makes.map((m) => (
                                            <tr key={m.make}>
                                                <Td>{m.make}</Td>
                                                <Td right>{m.count}</Td>
                                                <Td right>{euro(m.avg_price)}</Td>
                                                <Td right>{pct(m.margin_pct)}</Td>
                                                <Td right>{num(m.avg_days)}</Td>
                                                <Td right>{m.in_stock}</Td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </Card>
                        <Card title="Modelli più venduti">
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-neutral-200 text-left text-neutral-600">
                                            <Th>Modello</Th>
                                            <Th right>Venduti</Th>
                                            <Th right>Prezzo medio</Th>
                                            <Th right>Margine</Th>
                                            <Th right>Giorni</Th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-neutral-100">
                                        {s.models.map((m) => (
                                            <tr key={m.name}>
                                                <Td>{m.name}</Td>
                                                <Td right>{m.count}</Td>
                                                <Td right>{euro(m.avg_price)}</Td>
                                                <Td right>{pct(m.margin_pct)}</Td>
                                                <Td right>{num(m.avg_days)}</Td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <p className="mt-3 text-xs text-neutral-500">«Giorni» è il tempo medio dall'acquisto alla vendita. «In vendita» sono i veicoli di quella marca disponibili oggi.</p>
                        </Card>
                    </div>

                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card title="Alimentazione dei veicoli venduti">
                            <ColumnChart
                                label="Veicoli venduti per alimentazione"
                                categories={s.fuels.map((x) => x.label)}
                                series={[{ name: 'Veicoli venduti', values: s.fuels.map((x) => x.count) }]}
                                format={vehicles}
                                axisFormat={intAxis}
                                height={300}
                                width={460}
                            />
                        </Card>
                        <Card title="Età dei veicoli venduti">
                            <ColumnChart
                                label="Veicoli venduti per età"
                                categories={s.ages.map((b) => b.label)}
                                series={[{ name: 'Veicoli venduti', values: s.ages.map((b) => b.count) }]}
                                format={vehicles}
                                axisFormat={intAxis}
                                height={300}
                                width={460}
                            />
                            <p className="mt-2 text-xs text-neutral-500">Anni dall'immatricolazione alla vendita, per i veicoli che hanno l'anno inserito.</p>
                        </Card>
                    </div>

                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card title="Come si divide il prezzo di vendita">
                            {split && (
                                <PieChart
                                    label="Come si divide in media il prezzo di vendita"
                                    slices={[
                                        { name: 'Acquisto', value: split.purchase, detail: `${euro(split.purchase)} · ${share(split.purchase)}` },
                                        { name: 'Lavorazioni e spese', value: split.works, detail: `${euro(split.works)} · ${share(split.works)}` },
                                        { name: 'Margine', value: Math.max(0, split.margin), detail: `${euro(split.margin)} · ${share(split.margin)}` },
                                    ]}
                                />
                            )}
                            <p className="mt-3 text-xs text-neutral-500">Media per veicolo venduto.</p>
                        </Card>
                        <Card title="Dati mese per mese">
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-neutral-200 text-left text-neutral-600">
                                            <Th>Mese</Th>
                                            <Th right>Inseriti</Th>
                                            <Th right>Venduti</Th>
                                            <Th right>Incasso</Th>
                                            <Th right>Margine</Th>
                                            <Th right>%</Th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-neutral-100">
                                        {s.months.map((m) => (
                                            <tr key={m.key}>
                                                <Td>{m.label}</Td>
                                                <Td right>{m.inserted}</Td>
                                                <Td right>{m.count}</Td>
                                                <Td right>{m.count ? euro(m.income) : '—'}</Td>
                                                <Td right>{m.count ? euro(m.net) : '—'}</Td>
                                                <Td right>{m.count && m.income ? pct((m.net / m.income) * 100) : '—'}</Td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </Card>
                    </div>
                </>
            )}

            <Card title="Confronto tra rivenditori">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[56rem] text-sm">
                        <thead>
                            <tr className="border-b border-neutral-200 text-left text-neutral-600">
                                <Th>Rivenditore</Th>
                                <Th right>Inseriti</Th>
                                <Th right>Venduti</Th>
                                <Th right>Incasso</Th>
                                <Th right>Margine</Th>
                                <Th right>Margine medio</Th>
                                <Th right>Prezzo medio</Th>
                                <Th right>Giorni medi</Th>
                                <Th right>In vendita oggi</Th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-neutral-100">
                            {s.tenants.map((t) => (
                                <tr key={t.id}>
                                    <td className="py-1.5 pr-3">
                                        <Link href={`/admin/tenants/${t.id}`} className="font-semibold text-brand-800 hover:underline">
                                            {t.name}
                                        </Link>
                                    </td>
                                    <Td right>{t.inserted}</Td>
                                    <Td right>{t.count}</Td>
                                    <Td right>{t.count ? euro(t.income) : '—'}</Td>
                                    <Td right>{t.count ? `${euro(t.net)} · ${pct(t.margin_pct)}` : '—'}</Td>
                                    <Td right>{euro(t.avg_net)}</Td>
                                    <Td right>{euro(t.avg_price)}</Td>
                                    <Td right>{num(t.avg_days)}</Td>
                                    <Td right>{t.in_stock ? `${t.in_stock} · ${euro(t.stock_value)}` : '0'}</Td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Card>
        </AdminLayout>
    );
}
