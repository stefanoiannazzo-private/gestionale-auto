import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { ColumnChart } from '../../../Components/charts';
import { Kpi, PERIODS, ReportTabs, euro, euroAxis } from '../../../Components/reports';
import { Button, Card, EmptyState, Field, Select, Textarea, cx, formatDate } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../../types';

type Cost = {
    id: number;
    description: string;
    category: string;
    category_label: string;
    kind: 'one_off' | 'recurring';
    frequency: 'monthly' | 'annual' | null;
    incurred_on: string | null;
    starts_on: string | null;
    ends_on: string | null;
    amount: string;
    vat_mode: 'add' | 'included' | 'exempt';
    vat_rate: number | null;
    deductible_percent: number;
    notes: string | null;
    net: string;
    vat: string;
    total: string;
};
type SaleRow = {
    id: number;
    date: string;
    customer: { id: number; name: string };
    vehicle: { id: number; title: string; plate: string | null };
    income: number;
    vehicle_costs: number;
    net: number;
};
type Props = {
    filters: { periodo: string; dal: string; al: string };
    balance: {
        income: number;
        costs: number;
        result: number;
        deductible: number;
        months: Array<{
            key: string;
            label: string;
            income: number;
            costs: number;
        }>;
        sales: SaleRow[];
    };
    costs: Cost[];
    options: {
        categories: Array<{ value: string; label: string }>;
        vat_modes: Array<{ value: string; label: string }>;
        vat_rates: number[];
    };
};

const input = 'mt-1 rounded-md border border-neutral-300 px-3 py-2 text-sm';
const parseMoney = (s: string): number | null => {
    const t = s.trim().replace(/\s|€/g, '');
    if (!t) return null;
    const n = t.includes(',') ? Number(t.replace(/\./g, '').replace(',', '.')) : Number(/^\d{1,3}(\.\d{3})+$/.test(t) ? t.replace(/\./g, '') : t);
    return Number.isFinite(n) && n > 0 ? Math.round(n * 100) : null;
};

export default function Balance({ filters, balance, costs, options }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const [f, setF] = useState(filters);
    const [tab, setTab] = useState<'costi' | 'entrate'>('costi');
    const [editing, setEditing] = useState<Cost | null>(null);
    const [formKey, setFormKey] = useState(0);

    function submit(e: FormEvent) {
        e.preventDefault();
        router.get(`${gestionalePath}/bilancio`, f.periodo === 'personalizzato' ? f : { periodo: f.periodo }, { preserveState: true, preserveScroll: true, replace: true });
    }

    return (
        <GestionaleLayout title="Statistiche e bilancio">
            <Head title="Bilancio" />
            <ReportTabs active="bilancio" />

            <Card>
                <form onSubmit={submit} className="flex flex-wrap items-end gap-3" aria-label="Periodo">
                    <label className="text-sm font-medium">
                        Periodo
                        <select value={f.periodo} onChange={(e) => setF({ ...f, periodo: e.target.value })} className={`${input} block`}>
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
                                <input type="date" value={f.dal} onChange={(e) => setF({ ...f, dal: e.target.value })} className={`${input} block`} />
                            </label>
                            <label className="text-sm font-medium">
                                Al
                                <input type="date" value={f.al} onChange={(e) => setF({ ...f, al: e.target.value })} className={`${input} block`} />
                            </label>
                        </>
                    )}
                    <Button type="submit">Applica</Button>
                </form>
                <p className="mt-2 text-xs text-neutral-500">
                    Periodo {formatDate(filters.dal)} – {formatDate(filters.al)}. I costi contano IVA inclusa (quanto si paga davvero); un costo annuale si divide in 12 mesi.
                </p>
            </Card>

            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <Kpi label="Entrate nette dalle vendite" value={euro(balance.income)} note="incasso − costi dei veicoli" />
                <Kpi label="Costi aziendali" value={euro(balance.costs)} note="affitto, carburante, utenze…" />
                <Kpi label="Risultato del periodo" value={euro(balance.result)} note="entrate nette − costi" tone={balance.result >= 0 ? 'pos' : 'neg'} />
                <Kpi label="Costi deducibili" value={euro(balance.deductible)} note="quota deducibile dell'imponibile" />
            </div>

            <Card title="Entrate e costi per mese">
                <ColumnChart
                    label="Entrate nette e costi aziendali per mese"
                    categories={balance.months.map((m) => m.label)}
                    series={[
                        {
                            name: 'Entrate nette dalle vendite',
                            values: balance.months.map((m) => Math.max(0, m.income)),
                        },
                        {
                            name: 'Costi aziendali',
                            values: balance.months.map((m) => m.costs),
                        },
                    ]}
                    format={(v) => euro(v)}
                    axisFormat={euroAxis}
                />
                {balance.months.some((m) => m.income < 0) && (
                    <p className="mt-2 text-xs text-neutral-500">I mesi con entrate nette negative (vendite in perdita) sono mostrati a zero nel grafico: il valore esatto è nella tabella Entrate.</p>
                )}
            </Card>

            <nav aria-label="Costi ed entrate" className="flex gap-1 border-b border-neutral-200">
                {(
                    [
                        ['costi', `Costi (${costs.length})`],
                        ['entrate', `Entrate (${balance.sales.length})`],
                    ] as const
                ).map(([k, l]) => (
                    <button
                        key={k}
                        type="button"
                        onClick={() => setTab(k)}
                        aria-pressed={tab === k}
                        className={cx(
                            '-mb-px border-b-2 px-3 py-2 text-sm',
                            tab === k ? 'border-brand-700 font-semibold text-brand-800' : 'border-transparent text-neutral-600 hover:text-neutral-900',
                        )}
                    >
                        {l}
                    </button>
                ))}
            </nav>

            {tab === 'costi' ? (
                <>
                    <CostForm
                        key={`${editing?.id ?? 'new'}-${formKey}`}
                        cost={editing}
                        options={options}
                        base={`${gestionalePath}/bilancio/costi`}
                        onDone={() => {
                            setEditing(null);
                            setFormKey((k) => k + 1);
                        }}
                    />
                    <CostList costs={costs} base={`${gestionalePath}/bilancio/costi`} onEdit={(c) => setEditing(c)} />
                </>
            ) : (
                <Card title="Entrate dalle vendite (automatiche)">
                    <p className="mb-3 text-sm text-neutral-600">
                        Una riga per ogni vendita confermata nel periodo: incasso (prezzo + consulenza) meno i costi del veicolo (acquisto, lavorazioni e spese).
                    </p>
                    {balance.sales.length === 0 ? (
                        <EmptyState>Nessuna vendita confermata nel periodo.</EmptyState>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[44rem] text-sm">
                                <thead>
                                    <tr className="border-b border-neutral-200 text-left text-neutral-600">
                                        <th className="py-2 pr-3 font-medium">Data</th>
                                        <th className="py-2 pr-3 font-medium">Pratica</th>
                                        <th className="py-2 pr-3 font-medium">Veicolo venduto</th>
                                        <th className="py-2 pr-3 text-right font-medium">Incasso</th>
                                        <th className="py-2 pr-3 text-right font-medium">Costi veicolo</th>
                                        <th className="py-2 text-right font-medium">Netto</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-neutral-100">
                                    {balance.sales.map((s) => (
                                        <tr key={s.id}>
                                            <td className="py-2 pr-3 whitespace-nowrap">{formatDate(s.date)}</td>
                                            <td className="py-2 pr-3 whitespace-nowrap">
                                                <Link href={`${gestionalePath}/pratiche/${s.id}`} className="text-brand-800 hover:underline">
                                                    Pratica n. {s.id}
                                                </Link>
                                            </td>
                                            <td className="py-2 pr-3">
                                                <Link href={`${gestionalePath}/veicoli/${s.vehicle.id}`} className="text-brand-800 hover:underline">
                                                    {s.vehicle.title}
                                                </Link>
                                                {s.vehicle.plate && <span className="text-neutral-600"> · {s.vehicle.plate}</span>}
                                                <span className="block text-xs text-neutral-600">{s.customer.name}</span>
                                            </td>
                                            <td className="py-2 pr-3 text-right whitespace-nowrap">{euro(s.income, 2)}</td>
                                            <td className="py-2 pr-3 text-right">− {euro(s.vehicle_costs, 2)}</td>
                                            <td className={`py-2 text-right font-semibold whitespace-nowrap ${s.net < 0 ? 'text-red-700' : ''}`}>{euro(s.net, 2)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            )}
        </GestionaleLayout>
    );
}

function CostForm({ cost, options, base, onDone }: { cost: Cost | null; options: Props['options']; base: string; onDone: () => void }) {
    const today = new Date().toISOString().slice(0, 10);
    const form = useForm({
        description: cost?.description ?? '',
        category: cost?.category ?? 'rent',
        kind: cost?.kind ?? ('one_off' as 'one_off' | 'recurring'),
        amount: cost?.amount ?? '',
        vat_mode: cost?.vat_mode ?? ('add' as 'add' | 'included' | 'exempt'),
        vat_rate: String(cost?.vat_rate ?? 22),
        deductible_percent: String(cost?.deductible_percent ?? 100),
        frequency: cost?.frequency ?? 'monthly',
        incurred_on: cost?.incurred_on ?? today,
        starts_on: cost?.starts_on ?? today.slice(0, 8) + '01',
        ends_on: cost?.ends_on ?? '',
        notes: cost?.notes ?? '',
    });
    const d = form.data;
    const e = form.errors as Record<string, string | undefined>;
    const recurring = d.kind === 'recurring';

    const amount = parseMoney(d.amount);
    const rate = d.vat_mode === 'exempt' ? 0 : Number(d.vat_rate);
    const calc =
        amount === null
            ? null
            : d.vat_mode === 'add'
              ? {
                    net: amount,
                    vat: Math.round((amount * rate) / 100),
                    total: amount + Math.round((amount * rate) / 100),
                }
              : d.vat_mode === 'included'
                ? {
                      net: Math.round((amount * 100) / (100 + rate)),
                      vat: amount - Math.round((amount * 100) / (100 + rate)),
                      total: amount,
                  }
                : { net: amount, vat: 0, total: amount };

    function submit(ev: FormEvent) {
        ev.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => onDone() };
        if (cost) form.put(`${base}/${cost.id}`, opts);
        else form.post(base, opts);
    }

    return (
        <Card title={cost ? `Modifica costo: ${cost.description}` : 'Nuovo costo'}>
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-3" noValidate>
                <div className="sm:col-span-2">
                    <Field label="Descrizione" placeholder="Es. Affitto capannone" value={d.description} onChange={(x) => form.setData('description', x.target.value)} error={e.description} />
                </div>
                <Select label="Categoria" value={d.category} options={options.categories} onChange={(x) => form.setData('category', x.target.value)} error={e.category} />

                <fieldset>
                    <legend className="block text-sm font-medium">Tipo di costo</legend>
                    <div className="mt-1 inline-flex overflow-hidden rounded-md border border-neutral-300">
                        {(
                            [
                                ['one_off', 'Una tantum'],
                                ['recurring', 'Periodico'],
                            ] as const
                        ).map(([v, l]) => (
                            <button
                                key={v}
                                type="button"
                                aria-pressed={d.kind === v}
                                onClick={() => form.setData('kind', v)}
                                className={cx('px-4 py-2 text-sm', d.kind === v ? 'bg-brand-700 font-semibold text-white' : 'bg-white hover:bg-neutral-100')}
                            >
                                {l}
                            </button>
                        ))}
                    </div>
                </fieldset>
                <Field label="Importo (€)" inputMode="decimal" placeholder="1.200,00" value={d.amount} onChange={(x) => form.setData('amount', x.target.value)} error={e.amount} />
                <Select label="L'importo scritto è" value={d.vat_mode} options={options.vat_modes} onChange={(x) => form.setData('vat_mode', x.target.value as typeof d.vat_mode)} error={e.vat_mode} />

                {d.vat_mode !== 'exempt' && (
                    <Select
                        label="Aliquota IVA"
                        value={d.vat_rate}
                        options={options.vat_rates.map((r) => ({
                            value: String(r),
                            label: `${r}%`,
                        }))}
                        onChange={(x) => form.setData('vat_rate', x.target.value)}
                        error={e.vat_rate}
                    />
                )}
                <Select
                    label="Deducibile"
                    value={d.deductible_percent}
                    options={Array.from({ length: 11 }, (_, i) => ({
                        value: String(i * 10),
                        label: `${i * 10}%`,
                    }))}
                    onChange={(x) => form.setData('deductible_percent', x.target.value)}
                    error={e.deductible_percent}
                />
                {recurring ? (
                    <>
                        <Select
                            label="Ricorrenza"
                            value={d.frequency}
                            options={[
                                {
                                    value: 'monthly',
                                    label: 'Mensile (importo al mese)',
                                },
                                {
                                    value: 'annual',
                                    label: "Annuale (importo all'anno)",
                                },
                            ]}
                            onChange={(x) => form.setData('frequency', x.target.value as 'monthly' | 'annual')}
                            error={e.frequency}
                        />
                        <Field label="Dal" type="date" value={d.starts_on} onChange={(x) => form.setData('starts_on', x.target.value)} error={e.starts_on} />
                        <Field label="Al" hint="Vuoto = senza scadenza." type="date" value={d.ends_on} onChange={(x) => form.setData('ends_on', x.target.value)} error={e.ends_on} />
                    </>
                ) : (
                    <Field label="Data" type="date" value={d.incurred_on} onChange={(x) => form.setData('incurred_on', x.target.value)} error={e.incurred_on} />
                )}
                <div className="sm:col-span-3">
                    <Textarea label="Note" hint="Facoltative." rows={2} value={d.notes} onChange={(x) => form.setData('notes', x.target.value)} error={e.notes} />
                </div>

                {calc && (
                    <dl className="flex flex-wrap gap-x-6 gap-y-1 rounded-md bg-neutral-50 px-4 py-3 text-sm sm:col-span-3">
                        <div>
                            <dt className="inline text-neutral-600">Imponibile </dt>
                            <dd className="inline font-semibold">{euro(calc.net, 2)}</dd>
                        </div>
                        <div>
                            <dt className="inline text-neutral-600">
                                IVA
                                {d.vat_mode !== 'exempt' ? ` ${rate}%` : ''}{' '}
                            </dt>
                            <dd className="inline font-semibold">{euro(calc.vat, 2)}</dd>
                        </div>
                        <div>
                            <dt className="inline text-neutral-600">Totale </dt>
                            <dd className="inline font-semibold">
                                {euro(calc.total, 2)}
                                {recurring ? (d.frequency === 'annual' ? " all'anno" : ' al mese') : ''}
                            </dd>
                        </div>
                        <div>
                            <dt className="inline text-neutral-600">Deducibile </dt>
                            <dd className="inline font-semibold">{euro(Math.round((calc.net * Number(d.deductible_percent)) / 100), 2)}</dd>
                        </div>
                    </dl>
                )}

                <div className="flex gap-3 sm:col-span-3">
                    <Button type="submit" disabled={form.processing}>
                        {cost ? 'Salva modifiche' : 'Salva costo'}
                    </Button>
                    {cost && (
                        <Button type="button" variant="secondary" onClick={onDone}>
                            Annulla
                        </Button>
                    )}
                </div>
            </form>
        </Card>
    );
}

function CostList({ costs, base, onEdit }: { costs: Cost[]; base: string; onEdit: (c: Cost) => void }) {
    const [ask, setAsk] = useState<number | null>(null);
    const vatLabel = (c: Cost) => (c.vat_mode === 'exempt' ? 'esente IVA' : c.vat_mode === 'included' ? `IVA inclusa ${c.vat_rate}%` : `+ IVA ${c.vat_rate}%`);
    return (
        <Card title="Costi registrati">
            {costs.length === 0 ? (
                <EmptyState>Nessun costo registrato. Aggiungi affitto, utenze, carburante e gli altri costi dell'attività.</EmptyState>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[44rem] text-sm">
                        <thead>
                            <tr className="border-b border-neutral-200 text-left text-neutral-600">
                                <th className="py-2 pr-3 font-medium">Costo</th>
                                <th className="py-2 pr-3 font-medium">Tipo e periodo</th>
                                <th className="py-2 pr-3 font-medium">IVA</th>
                                <th className="py-2 pr-3 text-right font-medium">Importo</th>
                                <th className="py-2 pr-3 text-right font-medium">Deducibile</th>
                                <th className="py-2" />
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-neutral-100">
                            {costs.map((c) => (
                                <tr key={c.id}>
                                    <td className="py-2 pr-3">
                                        <span className="font-medium">{c.description}</span>
                                        <span className="block text-xs text-neutral-600">{c.category_label}</span>
                                    </td>
                                    <td className="py-2 pr-3">
                                        {c.kind === 'one_off' ? 'Una tantum' : `Periodico · ${c.frequency === 'annual' ? 'annuale' : 'mensile'}`}
                                        <span className="block text-xs text-neutral-600">
                                            {c.kind === 'one_off' ? formatDate(c.incurred_on) : `${formatDate(c.starts_on)} → ${c.ends_on ? formatDate(c.ends_on) : 'senza scadenza'}`}
                                        </span>
                                    </td>
                                    <td className="py-2 pr-3">
                                        {vatLabel(c)}
                                        <span className="block text-xs text-neutral-600">imponibile {c.net}</span>
                                    </td>
                                    <td className="py-2 pr-3 text-right font-semibold whitespace-nowrap">
                                        {c.total}
                                        {c.kind === 'recurring' && <span className="block text-xs font-normal text-neutral-600">{c.frequency === 'annual' ? "all'anno" : 'al mese'}</span>}
                                    </td>
                                    <td className="py-2 pr-3 text-right">{c.deductible_percent}%</td>
                                    <td className="py-2 text-right whitespace-nowrap">
                                        {ask === c.id ? (
                                            <span className="flex justify-end gap-3">
                                                <button
                                                    type="button"
                                                    className="font-semibold text-red-700"
                                                    onClick={() =>
                                                        router.delete(`${base}/${c.id}`, {
                                                            preserveScroll: true,
                                                            onFinish: () => setAsk(null),
                                                        })
                                                    }
                                                >
                                                    Elimina
                                                </button>
                                                <button type="button" onClick={() => setAsk(null)}>
                                                    No
                                                </button>
                                            </span>
                                        ) : (
                                            <span className="flex justify-end gap-3">
                                                <button
                                                    type="button"
                                                    className="text-brand-800 hover:underline"
                                                    onClick={() => {
                                                        onEdit(c);
                                                        window.scrollTo({
                                                            top: 0,
                                                            behavior: 'smooth',
                                                        });
                                                    }}
                                                >
                                                    Modifica
                                                </button>
                                                <button type="button" className="text-neutral-600 hover:text-red-700" onClick={() => setAsk(c.id)}>
                                                    Elimina
                                                </button>
                                            </span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </Card>
    );
}
