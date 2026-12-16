import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { Button, Card, StatusBadge, cx, formatDate, formatDateTime } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../../types';

type Line = {
    index: number;
    code: string | null;
    description: string;
    quantity: string;
    unit_price: string | null;
    discount: string | null;
    amount: string | null;
    vat_rate: number | null;
    plate: string | null;
    plate_note: string | null;
};
type Entry = { id: number; title: string; plate: string | null; sold: boolean };
type Option = { value: number; label: string };
type Props = {
    import: {
        id: number;
        status: string;
        status_label: string;
        open: boolean;
        failed: boolean;
        original_name: string;
        mime: string;
        file_url: string;
        layout: string | null;
        parser: string | null;
        extracted_text: string | null;
        warnings: string[];
        error: string | null;
        created_at: string;
        created_by: string | null;
        confirmed_at: string | null;
        confirmed_by: string | null;
    };
    invoice: {
        supplier: string | null;
        supplier_vat: string | null;
        number: string | null;
        date: string | null;
        net: string | null;
        vat: string | null;
        total: string | null;
        lines: Line[];
    } | null;
    plates: Array<{ plate: string; entry: Entry | null }>;
    supplierMatch: { id: number; name: string; archived: boolean } | null;
    suppliers: Option[];
    openEntries: Option[];
    duplicate: { id: number } | null;
    result: {
        costs: number;
        vehicles: number;
        products_new: number;
        products_updated: number;
        supplier: { id: number; name: string } | null;
        costs_list: Array<{ entry_id: number; vehicle: string | null; plate: string | null; description: string; total: string | null }>;
    } | null;
};

const euro = (s: string | null) => (s === null ? '—' : `${s} €`);
const toCents = (s: string | null) => (s === null ? 0 : Math.round(Number(s.replace(/\./g, '').replace(',', '.')) * 100));
const fromCents = (c: number) => (c / 100).toLocaleString('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export default function Invoice({ import: imp, invoice, plates, supplierMatch, suppliers, openEntries, duplicate, result }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/importazioni/${imp.id}`;
    const busy = imp.status === 'queued' || imp.status === 'processing';

    useEffect(() => {
        if (!busy) return;
        const t = setInterval(() => router.reload(), 2000);
        return () => clearInterval(t);
    }, [busy]);

    const title = invoice?.number ? `Fattura n. ${invoice.number}` : `Importazione n. ${imp.id}`;

    return (
        <GestionaleLayout title={title}>
            <Head title={title} />
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <StatusBadge status={imp.status} label={imp.status_label} />
                <span className="text-sm text-neutral-700">
                    {imp.original_name} · {imp.layout} · caricata {formatDateTime(imp.created_at)}
                    {imp.created_by ? ` da ${imp.created_by}` : ''}
                </span>
            </div>
            <div className="grid gap-6 xl:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
                <div className="space-y-6">
                    <Card title="Documento">
                        {imp.status === 'discarded' ? (
                            <p className="text-sm text-neutral-600">Importazione scartata: il file è stato eliminato.</p>
                        ) : (
                            <>
                                <iframe src={imp.file_url} title="Anteprima della fattura" className="h-[480px] w-full rounded border border-neutral-200 xl:h-[720px]" />
                                <a href={imp.file_url} target="_blank" rel="noreferrer" className="mt-2 inline-block text-sm text-brand-800 hover:underline">
                                    Apri in una nuova scheda
                                </a>
                            </>
                        )}
                    </Card>
                    {imp.extracted_text && (
                        <Card title="Testo letto">
                            <details>
                                <summary className="cursor-pointer text-sm text-neutral-700">Mostra il testo ricavato dal PDF (interprete {imp.parser})</summary>
                                <pre className="mt-3 max-h-80 overflow-auto rounded bg-neutral-50 p-3 text-xs whitespace-pre-wrap">{imp.extracted_text}</pre>
                            </details>
                        </Card>
                    )}
                </div>

                <div className="space-y-6">
                    {busy && (
                        <Card title="Lettura in corso">
                            <p className="text-sm text-neutral-700">Sto leggendo la fattura. La pagina si aggiorna da sola.</p>
                        </Card>
                    )}
                    {imp.error && (
                        <div className="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
                            <p className="font-medium">{imp.error}</p>
                            {imp.failed && (
                                <div className="mt-2 flex flex-wrap gap-4">
                                    <button type="button" className="font-semibold underline" onClick={() => router.post(`${base}/riprova`, {}, { preserveScroll: true })}>
                                        Riprova la lettura
                                    </button>
                                    <button type="button" className="font-semibold underline" onClick={() => router.post(`${base}/scarta`)}>
                                        Scarta ed elimina il file
                                    </button>
                                </div>
                            )}
                        </div>
                    )}
                    {duplicate && (
                        <div className="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                            Questa fattura (stesso fornitore, numero e data) è già stata confermata nell'
                            <Link href={`${gestionalePath}/importazioni/${duplicate.id}`} className="font-semibold underline">
                                importazione n. {duplicate.id}
                            </Link>
                            . Confermandola di nuovo, le spese verrebbero registrate due volte.
                        </div>
                    )}
                    {imp.warnings.length > 0 && (
                        <ul className="list-disc space-y-1 rounded-md border border-amber-200 bg-amber-50 py-3 pr-4 pl-8 text-sm text-amber-950">
                            {imp.warnings.map((w) => (
                                <li key={w}>{w}</li>
                            ))}
                        </ul>
                    )}
                    {invoice && <Summary invoice={invoice} />}
                    {result && <Result result={result} confirmedAt={imp.confirmed_at} confirmedBy={imp.confirmed_by} base={gestionalePath} />}
                    {imp.open && invoice && (
                        <ReviewForm base={base} gestionalePath={gestionalePath} invoice={invoice} plates={plates} supplierMatch={supplierMatch} suppliers={suppliers} openEntries={openEntries} duplicate={duplicate !== null} />
                    )}
                </div>
            </div>
        </GestionaleLayout>
    );
}

function Summary({ invoice: d }: { invoice: NonNullable<Props['invoice']> }) {
    const row = (label: string, value: string | null) => (
        <div className="flex justify-between gap-4 py-1">
            <dt className="text-neutral-600">{label}</dt>
            <dd className="text-right font-medium">{value ?? '—'}</dd>
        </div>
    );
    return (
        <Card title="Fattura letta">
            <dl className="divide-y divide-neutral-100 text-sm">
                {row('Fornitore', d.supplier ? `${d.supplier}${d.supplier_vat ? ` · P. IVA ${d.supplier_vat}` : ''}` : null)}
                {row('Numero e data', d.number ? `n. ${d.number}${d.date ? ` del ${formatDate(d.date)}` : ''}` : null)}
                {row('Righe lette', String(d.lines.length))}
                {row('Imponibile', euro(d.net))}
                {row('IVA', euro(d.vat))}
                {row('Totale documento', euro(d.total))}
            </dl>
        </Card>
    );
}

function ReviewForm({
    base,
    gestionalePath,
    invoice,
    plates,
    supplierMatch,
    suppliers,
    openEntries,
    duplicate,
}: {
    base: string;
    gestionalePath: string;
    invoice: NonNullable<Props['invoice']>;
    plates: Props['plates'];
    supplierMatch: Props['supplierMatch'];
    suppliers: Option[];
    openEntries: Option[];
    duplicate: boolean;
}) {
    // Gruppi nell'ordine della fattura: prima le righe senza targa (se ci sono), poi una per targa.
    const groups = useMemo(() => {
        const out: Array<{ key: string; plate: string | null; note: string | null; lines: Line[] }> = [];
        for (const l of invoice.lines) {
            const key = l.plate ?? '—';
            let g = out.find((x) => x.key === key);
            if (!g) {
                g = { key, plate: l.plate, note: l.plate_note, lines: [] };
                out.push(g);
            }
            g.lines.push(l);
        }
        return out;
    }, [invoice.lines]);
    const found = (plate: string | null) => plates.find((p) => p.plate === plate)?.entry ?? null;

    // Veicolo scelto per ogni gruppo: quello della targa, se esiste; righe spuntate: quelle con un veicolo.
    const [vehicleFor, setVehicleFor] = useState<Record<string, string>>(() =>
        Object.fromEntries(groups.map((g) => [g.key, found(g.plate) ? String(found(g.plate)!.id) : ''])),
    );
    const [checked, setChecked] = useState<Record<number, boolean>>(() => Object.fromEntries(invoice.lines.map((l) => [l.index, found(l.plate) !== null])));
    const [supplier, setSupplier] = useState(supplierMatch ? String(supplierMatch.id) : invoice.supplier ? 'new' : '');
    const [saveProducts, setSaveProducts] = useState(true);
    const [askDiscard, setAskDiscard] = useState(false);
    const form = useForm({});

    const selected = invoice.lines.filter((l) => checked[l.index] && vehicleFor[l.plate ?? '—']);
    const selectedTotal = selected.reduce((s, l) => s + toCents(l.amount), 0);
    const vehicles = new Set(selected.map((l) => vehicleFor[l.plate ?? '—'])).size;

    function submit(ev: FormEvent) {
        ev.preventDefault();
        const assign: Record<number, string> = {};
        for (const l of selected) assign[l.index] = vehicleFor[l.plate ?? '—'];
        form.transform(() => ({
            supplier_id: supplier === 'new' || supplier === '' ? null : Number(supplier),
            create_supplier: supplier === 'new',
            assign,
            save_products: saveProducts,
        }));
        form.post(`${base}/conferma-fattura`, { preserveScroll: true });
    }

    return (
        <form onSubmit={submit} noValidate className="space-y-6">
            <Card title="Fornitore">
                <label htmlFor="inv-supplier" className="mb-1 block text-sm text-neutral-700">
                    {supplierMatch ? 'Trovato in anagrafica con la stessa partita IVA o ragione sociale.' : 'Non è ancora in anagrafica: lo creo con i dati della fattura, oppure scegline uno.'}
                </label>
                <select id="inv-supplier" value={supplier} onChange={(e) => setSupplier(e.target.value)} className="w-full rounded-md border border-neutral-300 px-2.5 py-2 text-sm">
                    {!supplierMatch && invoice.supplier && <option value="new">Crea il nuovo fornitore «{invoice.supplier}»</option>}
                    {!supplierMatch && !invoice.supplier && <option value="">— Scegli —</option>}
                    {supplierMatch?.archived && <option value={supplierMatch.id}>{supplierMatch.name} (archiviato)</option>}
                    {suppliers.map((s) => (
                        <option key={s.value} value={s.value}>
                            {s.label}
                        </option>
                    ))}
                </select>
            </Card>

            <Card title="Righe e veicoli">
                <p className="mb-3 text-sm text-neutral-700">
                    Ogni riga spuntata diventa una spesa <strong>«Ricambi»</strong> sul veicolo indicato, con il fornitore, la data e l'IVA della fattura. Le righe di una targa che non è in archivio restano fuori, a meno che tu non scelga un veicolo.
                </p>
                <div className="space-y-5">
                    {groups.map((g) => {
                        const entry = found(g.plate);
                        const groupTotal = g.lines.reduce((s, l) => s + toCents(l.amount), 0);
                        const allOn = g.lines.every((l) => checked[l.index]);
                        return (
                            <section key={g.key} className="rounded-md border border-neutral-200">
                                <header className="flex flex-wrap items-center justify-between gap-2 border-b border-neutral-200 bg-neutral-50 px-3 py-2">
                                    <div className="min-w-0">
                                        <p className="text-sm font-semibold">
                                            {g.plate ? (
                                                <>
                                                    <span className="rounded border border-neutral-400 bg-white px-1.5 font-mono tracking-wide">{g.plate}</span>
                                                    {g.note ? <span className="ml-2 font-normal text-neutral-600">{g.note}</span> : null}
                                                </>
                                            ) : (
                                                'Righe senza targa'
                                            )}
                                        </p>
                                        <p className="text-xs text-neutral-600">
                                            {g.lines.length === 1 ? '1 riga' : `${g.lines.length} righe`} · {fromCents(groupTotal)} € + IVA
                                        </p>
                                    </div>
                                    <label className="flex items-center gap-1.5 text-xs text-neutral-700">
                                        <input
                                            type="checkbox"
                                            checked={allOn}
                                            onChange={(e) => setChecked((c) => ({ ...c, ...Object.fromEntries(g.lines.map((l) => [l.index, e.target.checked])) }))}
                                        />
                                        tutte
                                    </label>
                                </header>
                                <div className="px-3 py-2">
                                    {entry ? (
                                        <p className={cx('text-sm', entry.sold && 'text-amber-900')}>
                                            Veicolo:{' '}
                                            <Link href={`${gestionalePath}/veicoli/${entry.id}`} className="font-medium text-brand-800 hover:underline">
                                                {entry.title}
                                            </Link>
                                            {entry.sold ? ' · già venduto: la spesa entra nel conto di quella vendita' : ''}
                                        </p>
                                    ) : (
                                        <div className="text-sm">
                                            <label htmlFor={`veh-${g.key}`} className="mb-1 block text-neutral-700">
                                                {g.plate ? `Nessun veicolo con targa ${g.plate} nel gestionale. Vuoi registrare le righe su un altro veicolo?` : 'Vuoi registrare queste righe su un veicolo?'}
                                            </label>
                                            <select
                                                id={`veh-${g.key}`}
                                                value={vehicleFor[g.key] ?? ''}
                                                onChange={(e) => {
                                                    const value = e.target.value;
                                                    setVehicleFor((v) => ({ ...v, [g.key]: value }));
                                                    // Scelto un veicolo, le righe del gruppo si spuntano tutte.
                                                    setChecked((c) => ({ ...c, ...Object.fromEntries(g.lines.map((l) => [l.index, value !== ''])) }));
                                                }}
                                                className="w-full rounded-md border border-neutral-300 px-2.5 py-1.5 text-sm"
                                            >
                                                <option value="">Nessuno: non registrare spese</option>
                                                {openEntries.map((o) => (
                                                    <option key={o.value} value={o.value}>
                                                        {o.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                    )}
                                </div>
                                <ul className="divide-y divide-neutral-100">
                                    {g.lines.map((l) => {
                                        const usable = !!vehicleFor[g.key];
                                        return (
                                            <li key={l.index} className={cx('px-3 py-2', !usable && 'text-neutral-500')}>
                                                <label className="flex items-start gap-2.5">
                                                    <input
                                                        type="checkbox"
                                                        className="mt-1"
                                                        disabled={!usable}
                                                        checked={usable && !!checked[l.index]}
                                                        onChange={(e) => setChecked((c) => ({ ...c, [l.index]: e.target.checked }))}
                                                        aria-label={`Registra ${l.description}`}
                                                    />
                                                    <span className="min-w-0 flex-1">
                                                        <span className="block text-sm font-medium">{l.description}</span>
                                                        <span className="block text-xs text-neutral-600">
                                                            {l.code ? `Cod. ${l.code} · ` : ''}
                                                            {l.quantity} × {euro(l.unit_price)}
                                                            {l.discount ? ` (sconto ${l.discount})` : ''} · IVA {l.vat_rate ?? '—'}%
                                                        </span>
                                                    </span>
                                                    <span className="text-sm font-semibold whitespace-nowrap">{euro(l.amount)}</span>
                                                </label>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </section>
                        );
                    })}
                </div>
            </Card>

            <Card title="Lista prodotti del fornitore">
                <label className="flex items-start gap-2 text-sm">
                    <input type="checkbox" className="mt-1" checked={saveProducts} onChange={(e) => setSaveProducts(e.target.checked)} />
                    <span>
                        Aggiungi le righe della fattura alla lista prodotti del fornitore (tutte, anche quelle senza veicolo). Un prodotto già presente, con lo stesso codice, aggiorna solo l'ultimo prezzo pagato.
                    </span>
                </label>
            </Card>

            <div className="flex flex-wrap items-center gap-3">
                <Button type="submit" disabled={form.processing || (supplier === '' && !supplierMatch)}>
                    {selected.length === 0
                        ? 'Conferma senza registrare spese'
                        : `Registra ${selected.length === 1 ? '1 spesa' : `${selected.length} spese`} su ${vehicles === 1 ? '1 veicolo' : `${vehicles} veicoli`} (${fromCents(selectedTotal)} € + IVA)`}
                </Button>
                {askDiscard ? (
                    <span className="flex items-center gap-3 text-sm">
                        <button type="button" className="font-semibold text-red-700" onClick={() => router.post(`${base}/scarta`)}>
                            Sì, scarta ed elimina il file
                        </button>
                        <button type="button" onClick={() => setAskDiscard(false)}>
                            No
                        </button>
                    </span>
                ) : (
                    <button type="button" className="text-sm text-neutral-600 hover:text-red-700" onClick={() => setAskDiscard(true)}>
                        Scarta la fattura
                    </button>
                )}
            </div>
            {duplicate && <p className="text-sm font-medium text-amber-900">Attenzione: questa fattura risulta già confermata.</p>}
        </form>
    );
}

function Result({ result: r, confirmedAt, confirmedBy, base }: { result: NonNullable<Props['result']>; confirmedAt: string | null; confirmedBy: string | null; base: string }) {
    return (
        <Card title="Fattura confermata">
            <p className="text-sm text-neutral-700">
                Confermata il {formatDateTime(confirmedAt)}
                {confirmedBy ? ` da ${confirmedBy}` : ''}. {r.costs === 0 ? 'Nessuna spesa registrata.' : `${r.costs === 1 ? '1 spesa registrata' : `${r.costs} spese registrate`} su ${r.vehicles === 1 ? '1 veicolo' : `${r.vehicles} veicoli`}.`}
                {r.supplier && (
                    <>
                        {' '}
                        Lista prodotti di{' '}
                        <Link href={`${base}/fornitori/${r.supplier.id}#prodotti`} className="font-medium text-brand-800 hover:underline">
                            {r.supplier.name}
                        </Link>
                        : {r.products_new} nuovi, {r.products_updated} aggiornati.
                    </>
                )}
            </p>
            {r.costs_list.length > 0 && (
                <ul className="mt-3 divide-y divide-neutral-100 text-sm">
                    {r.costs_list.map((c, i) => (
                        <li key={i} className="flex flex-wrap justify-between gap-2 py-1.5">
                            <span className="min-w-0">
                                <Link href={`${base}/veicoli/${c.entry_id}#costi`} className="text-brand-800 hover:underline">
                                    {c.vehicle}
                                    {c.plate ? ` · ${c.plate}` : ''}
                                </Link>
                                <span className="block text-xs text-neutral-600">{c.description}</span>
                            </span>
                            <span className="font-medium whitespace-nowrap">{euro(c.total)} IVA incl.</span>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}
