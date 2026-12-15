import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import { readScan } from '../../../lib/scanOcr';
import { Button, Card, StatusBadge, cx, formatDateTime } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../../types';

type FieldRow = { key: string; label: string; value: string; from_document: boolean };
type Details = {
    title: string;
    supplier: string | null;
    supplier_vat: string | null;
    order_number: string | null;
    stock_id: string | null;
    margin_scheme: boolean;
    vehicle: string | null;
    fees: Array<{ description: string; amount: string | null; reverse_charge: boolean }>;
    fees_total: string | null;
    total: string | null;
    fees_addable: boolean;
};
type Match = { vehicle_id: number; by: 'telaio' | 'targa'; title: string; open_entry_id: number | null; current: Record<string, string> };
type Props = {
    import: {
        id: number;
        status: string;
        status_label: string;
        open: boolean;
        original_name: string;
        mime: string;
        file_url: string;
        text_source: string | null;
        parser: string | null;
        extracted_text: string | null;
        warnings: string[];
        details: Details | null;
        can_read_in_browser: boolean;
        error: string | null;
        created_at: string;
        created_by: string | null;
        confirmed_at: string | null;
        confirmed_by: string | null;
        vehicle: { id: number; title: string } | null;
    };
    fields: FieldRow[];
    matches: Match[];
    types: Array<{ value: string; label: string }>;
    catalog: Record<string, Array<{ name: string; models: string[] }>>;
    canEconomics: boolean;
};

const sourceLabel: Record<string, string> = { pdf_text: 'testo del PDF', ocr: 'scansione (OCR)', ocr_browser: 'scansione letta sul dispositivo', none: 'nessuno' };
type Mode = 'new' | 'new_cycle' | 'update';
// Confronto senza spazi, punti e maiuscole: «ZZ 002 DM» e «ZZ002DM» sono lo stesso valore.
const same = (s: string) => s.replace(/[\s.\-/]/g, '').toUpperCase();

export default function Show({ import: imp, fields, matches, types, catalog }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/importazioni/${imp.id}`;
    const busy = imp.status === 'queued' || imp.status === 'processing';

    // Lettura in corso: la pagina si aggiorna da sola finché il documento non è pronto.
    useEffect(() => {
        if (!busy) return;
        const t = setInterval(() => router.reload({ only: ['import', 'fields', 'matches'] }), 2000);
        return () => clearInterval(t);
    }, [busy]);

    const vinMatch = matches.some((m) => m.by === 'telaio');
    const first = matches[0];
    const initialMode: Mode = first ? (first.open_entry_id ? 'update' : 'new_cycle') : 'new';
    const initialTarget = first ? String(first.open_entry_id ?? first.vehicle_id) : '';

    return (
        <GestionaleLayout title={`Importazione n. ${imp.id}`}>
            <Head title={`Importazione n. ${imp.id}`} />
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <StatusBadge status={imp.status} label={imp.status_label} />
                <span className="text-sm text-neutral-700">
                    {imp.original_name} · caricato {formatDateTime(imp.created_at)}
                    {imp.created_by ? ` da ${imp.created_by}` : ''}
                </span>
            </div>
            <div className="grid gap-6 xl:grid-cols-2">
                <div className="space-y-6">
                    <Card title="Documento">
                        {imp.status === 'discarded' ? (
                            <p className="text-sm text-neutral-600">Importazione scartata: il file è stato eliminato.</p>
                        ) : imp.mime === 'application/pdf' ? (
                            <iframe src={imp.file_url} title="Anteprima del documento" className="h-[640px] w-full rounded border border-neutral-200" />
                        ) : (
                            <img src={imp.file_url} alt="Anteprima del documento" className="max-h-[640px] w-full rounded border border-neutral-200 object-contain" />
                        )}
                        {imp.status !== 'discarded' && (
                            <a href={imp.file_url} target="_blank" rel="noreferrer" className="mt-2 inline-block text-sm text-brand-800 hover:underline">
                                Apri in una nuova scheda
                            </a>
                        )}
                    </Card>
                    {imp.extracted_text && (
                        <Card title="Testo letto">
                            <details>
                                <summary className="cursor-pointer text-sm text-neutral-700">
                                    Mostra il testo ricavato ({sourceLabel[imp.text_source ?? 'none']}, interprete {imp.parser})
                                </summary>
                                <pre className="mt-3 max-h-80 overflow-auto rounded bg-neutral-50 p-3 text-xs whitespace-pre-wrap">{imp.extracted_text}</pre>
                            </details>
                        </Card>
                    )}
                </div>

                <div className="space-y-6">
                    {busy && (
                        <Card title="Lettura in corso">
                            <p className="text-sm text-neutral-700">Sto leggendo il documento. La pagina si aggiorna da sola.</p>
                        </Card>
                    )}
                    {imp.status === 'confirmed' && (
                        <Card title="Confermata">
                            <p className="text-sm text-neutral-700">
                                Confermata il {formatDateTime(imp.confirmed_at)}
                                {imp.confirmed_by ? ` da ${imp.confirmed_by}` : ''}.{' '}
                                {imp.vehicle && (
                                    <Link href={`${gestionalePath}/veicoli/${imp.vehicle.id}`} className="font-medium text-brand-800 hover:underline">
                                        Apri {imp.vehicle.title}
                                    </Link>
                                )}
                            </p>
                        </Card>
                    )}
                    {imp.error && (
                        <div className="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
                            <p className="font-medium">{imp.error}</p>
                            {imp.open && (
                                <div className="mt-2 flex flex-wrap gap-3">
                                    <button type="button" className="font-semibold underline" onClick={() => router.post(`${base}/riprova`, {}, { preserveScroll: true })}>
                                        Riprova la lettura
                                    </button>
                                    <span>oppure compila i campi qui sotto.</span>
                                </div>
                            )}
                        </div>
                    )}
                    {imp.can_read_in_browser && <ScanReader base={base} fileUrl={imp.file_url} mime={imp.mime} again={imp.status === 'needs_review'} />}
                    {imp.warnings.length > 0 && (
                        <ul className="list-disc space-y-1 rounded-md border border-amber-200 bg-amber-50 py-3 pr-4 pl-8 text-sm text-amber-950">
                            {imp.warnings.map((w) => (
                                <li key={w}>{w}</li>
                            ))}
                        </ul>
                    )}
                    {imp.details && <ContractSummary details={imp.details} />}
                    {imp.open && (
                        <ReviewForm
                            key={`${imp.status}-${imp.id}`}
                            base={base}
                            fields={fields}
                            matches={matches}
                            types={types}
                            catalog={catalog}
                            vinMatch={vinMatch}
                            initialMode={initialMode}
                            initialTarget={initialTarget}
                            feesAddable={imp.details?.fees_addable ?? false}
                            feesTotal={imp.details?.fees_total ?? null}
                        />
                    )}
                </div>
            </div>
        </GestionaleLayout>
    );
}

function ReviewForm({
    base,
    fields,
    matches,
    types,
    catalog,
    vinMatch,
    initialMode,
    initialTarget,
    feesAddable,
    feesTotal,
}: {
    base: string;
    fields: FieldRow[];
    matches: Match[];
    types: Props['types'];
    catalog: Props['catalog'];
    vinMatch: boolean;
    initialMode: Mode;
    initialTarget: string;
    feesAddable: boolean;
    feesTotal: string | null;
}) {
    const initialValues = Object.fromEntries(fields.map((f) => [f.key, f.value]));
    const target = (mode: Mode, id: string) => matches.find((m) => String(mode === 'update' ? m.open_entry_id : m.vehicle_id) === id);
    const defaultApply = (mode: Mode, id: string, values: Record<string, string>) => {
        const m = target(mode, id);
        if (!m) return [];
        // Proposti: i campi letti o scritti che mancano sulla scheda; km e acquisto per un nuovo ingresso.
        return fields
            .filter((f) => values[f.key] !== '' && same(values[f.key]) !== same(m.current[f.key] ?? ''))
            .filter((f) => (m.current[f.key] ?? '') === '' || (mode === 'new_cycle' && ['mileage_km', 'purchase_date', 'purchase_price'].includes(f.key)))
            .map((f) => f.key);
    };

    const [mode, setMode] = useState<Mode>(initialMode);
    const [targetId, setTargetId] = useState(initialTarget);
    const [apply, setApply] = useState<string[]>(() => defaultApply(initialMode, initialTarget, initialValues));
    const [askDiscard, setAskDiscard] = useState(false);
    const form = useForm<Record<string, string>>({ ...initialValues, type: initialValues.type || '' });
    const v = form.data;
    const e = form.errors as Record<string, string | undefined>;
    const makes = catalog[v.type || 'car'] ?? [];
    const models = makes.find((m) => m.name.toLowerCase() === (v.make ?? '').toLowerCase())?.models ?? [];
    const plateOnly = matches.length > 0 && !vinMatch;
    const [differentVehicle, setDifferentVehicle] = useState(false);
    const [addFees, setAddFees] = useState(feesAddable);
    const current = mode === 'new' ? null : target(mode, targetId);

    function choose(nextMode: Mode, id: string) {
        setMode(nextMode);
        setTargetId(id);
        setApply(defaultApply(nextMode, id, v));
    }

    function submit(ev: FormEvent) {
        ev.preventDefault();
        form.transform((d) => ({ ...d, mode, target_id: mode === 'new' ? null : targetId, apply: mode === 'new' ? [] : apply, ignore_plate_match: differentVehicle, add_fees: feesAddable && addFees }));
        form.post(`${base}/conferma`, { preserveScroll: true });
    }

    const editable = (key: string) => mode === 'new' || apply.includes(key) || !current;
    const input = (f: FieldRow) => {
        const common = {
            id: `f-${f.key}`,
            value: v[f.key] ?? '',
            onChange: (x: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => form.setData(f.key, x.target.value),
            className: cx('w-full rounded-md border px-2.5 py-1.5 text-sm', e[f.key] ? 'border-red-500' : 'border-neutral-300', !editable(f.key) && 'bg-neutral-50 text-neutral-500'),
        };
        if (f.key === 'type')
            return (
                <select {...common}>
                    <option value="">— Scegli —</option>
                    {types.map((t) => (
                        <option key={t.value} value={t.value}>
                            {t.label}
                        </option>
                    ))}
                </select>
            );
        if (f.key === 'make') return <input {...common} list="imp-makes" autoComplete="off" />;
        if (f.key === 'model') return <input {...common} list="imp-models" autoComplete="off" />;
        if (f.key === 'purchase_date') return <input {...common} type="date" />;
        const numeric = ['registration_year', 'registration_month', 'mileage_km'].includes(f.key);
        return <input {...common} inputMode={numeric || f.key === 'purchase_price' ? 'numeric' : undefined} />;
    };

    return (
        <form onSubmit={submit} noValidate className="space-y-6">
            <Card title="Dove usare i dati">
                <div className="space-y-2 text-sm">
                    {matches.map((m) => {
                        const nextMode: Mode = m.open_entry_id ? 'update' : 'new_cycle';
                        const id = String(m.open_entry_id ?? m.vehicle_id);
                        return (
                            <label key={m.vehicle_id} className="flex items-start gap-2">
                                <input type="radio" name="mode" className="mt-1" checked={mode === nextMode && targetId === id} onChange={() => choose(nextMode, id)} />
                                <span>
                                    {m.open_entry_id ? 'Aggiorna la scheda esistente ' : 'Nuovo ingresso in stock del veicolo già venduto '}
                                    <strong>{m.title}</strong>
                                    <span className="text-neutral-600"> (stesso {m.by})</span>
                                </span>
                            </label>
                        );
                    })}
                    <label className={cx('flex items-start gap-2', vinMatch && 'text-neutral-400')}>
                        <input type="radio" name="mode" className="mt-1" disabled={vinMatch} checked={mode === 'new'} onChange={() => choose('new', '')} />
                        <span>
                            Crea un nuovo veicolo in bozza
                            {vinMatch ? ' (non possibile: il telaio esiste già)' : ''}
                        </span>
                    </label>
                    {mode === 'new' && plateOnly && (
                        <label className="ml-6 flex items-center gap-2 text-amber-900">
                            <input type="checkbox" checked={differentVehicle} onChange={(x) => setDifferentVehicle(x.target.checked)} />
                            Confermo che è un veicolo diverso da quello con la stessa targa
                        </label>
                    )}
                </div>
            </Card>

            <Card title={current ? 'Confronto con la scheda esistente' : 'Dati del veicolo'}>
                <p className="mb-3 text-xs text-neutral-600">
                    <span className="mr-1 inline-block rounded bg-sky-100 px-1.5 text-sky-900">dal documento</span> valore letto, da controllare ·{' '}
                    <span className="mr-1 inline-block rounded bg-neutral-100 px-1.5">da inserire</span> non trovato: resta vuoto se non lo scrivi tu.
                    {current ? ' Sulla scheda esistente vengono scritti solo i campi spuntati.' : ''}
                </p>
                <datalist id="imp-makes">
                    {makes.map((m) => (
                        <option key={m.name} value={m.name} />
                    ))}
                </datalist>
                <datalist id="imp-models">
                    {models.map((m) => (
                        <option key={m} value={m} />
                    ))}
                </datalist>
                <div className="divide-y divide-neutral-100">
                    {fields.map((f) => (
                        <div key={f.key} className="grid items-center gap-2 py-2 sm:grid-cols-[11rem_1fr_auto]">
                            <label htmlFor={`f-${f.key}`} className="text-sm font-medium">
                                {f.label}
                                <span className={cx('ml-2 inline-block rounded px-1.5 text-[11px] font-normal', f.from_document ? 'bg-sky-100 text-sky-900' : 'bg-neutral-100 text-neutral-600')}>
                                    {f.from_document ? 'dal documento' : 'da inserire'}
                                </span>
                            </label>
                            <div>
                                {input(f)}
                                {current && (
                                    <p className="mt-0.5 text-xs text-neutral-500">
                                        Sulla scheda: {current.current[f.key] ? (f.key === 'type' ? (types.find((t) => t.value === current.current[f.key])?.label ?? current.current[f.key]) : current.current[f.key]) : '—'}
                                    </p>
                                )}
                                {e[f.key] && <p className="mt-0.5 text-xs text-red-700">{e[f.key]}</p>}
                            </div>
                            {current && (
                                <label className="flex items-center gap-1.5 text-xs text-neutral-700">
                                    <input
                                        type="checkbox"
                                        aria-label={`Scrivi ${f.label.toLowerCase()} sulla scheda`}
                                        checked={apply.includes(f.key)}
                                        disabled={(v[f.key] ?? '') === ''}
                                        onChange={(x) => setApply(x.target.checked ? [...apply, f.key] : apply.filter((k) => k !== f.key))}
                                    />
                                    scrivi
                                </label>
                            )}
                        </div>
                    ))}
                </div>
                {e.target_id && <p className="mt-2 text-sm text-red-700">{e.target_id}</p>}
            </Card>

            {feesAddable && (
                <label className="flex items-start gap-2 rounded-md border border-neutral-200 bg-white px-4 py-3 text-sm">
                    <input type="checkbox" className="mt-1" checked={addFees} onChange={(x) => setAddFees(x.target.checked)} />
                    <span>
                        Registra le commissioni AUTO1{feesTotal ? ` (${feesTotal} €)` : ''} come spese del veicolo
                        <span className="block text-xs text-neutral-600">Una voce per commissione, fornitore AUTO1, senza IVA (inversione contabile). Le ritrovi in Costi e entrano nel margine.</span>
                    </span>
                </label>
            )}

            <div className="flex flex-wrap items-center gap-3">
                <Button type="submit" disabled={form.processing || (mode === 'new' && plateOnly && !differentVehicle)}>
                    {mode === 'new' ? 'Crea la scheda in bozza' : mode === 'update' ? `Aggiorna ${apply.length === 1 ? '1 campo' : `${apply.length} campi`}` : 'Apri il nuovo ingresso'}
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
                        Scarta importazione
                    </button>
                )}
            </div>
            <p className="text-xs text-neutral-500">Confermando, il documento viene allegato ai documenti d'acquisto dell'ingresso. La scheda resta in bozza: nulla viene pubblicato.</p>
        </form>
    );
}

/** Riepilogo del contratto riconosciuto: dati che non sono campi della scheda. */
function ContractSummary({ details: d }: { details: Details }) {
    const row = (label: string, value: string | null | undefined) =>
        value ? (
            <div className="flex justify-between gap-4 py-1">
                <dt className="text-neutral-600">{label}</dt>
                <dd className="text-right font-medium">{value}</dd>
            </div>
        ) : null;
    return (
        <Card title={d.title}>
            <dl className="divide-y divide-neutral-100 text-sm">
                {row('Venditore', d.supplier ? `${d.supplier}${d.supplier_vat ? ` · P. IVA ${d.supplier_vat}` : ''}` : null)}
                {row('Numero d\'ordine', d.order_number)}
                {row('Codice stock AUTO1', d.stock_id)}
                {row('Prezzo del veicolo', d.vehicle ? `${d.vehicle} €${d.margin_scheme ? ' · regime del margine' : ''}` : null)}
                {d.fees.map((f) => row(f.description, f.amount ? `${f.amount} €${f.reverse_charge ? ' · inversione contabile' : ''}` : 'non leggibile'))}
                {row('Totale da pagare', d.total ? `${d.total} €` : null)}
            </dl>
        </Card>
    );
}

/** Lettura di una scansione sul dispositivo di chi guarda: al server va solo il testo. */
function ScanReader({ base, fileUrl, mime, again }: { base: string; fileUrl: string; mime: string; again: boolean }) {
    const [state, setState] = useState<{ busy: boolean; message: string; ratio: number; error: string | null }>({ busy: false, message: '', ratio: 0, error: null });

    async function run() {
        setState({ busy: true, message: 'Avvio…', ratio: 0, error: null });
        try {
            const text = await readScan(fileUrl, mime, (message, ratio) => setState((s) => ({ ...s, message, ratio })));
            router.post(`${base}/testo-scansione`, { text }, { preserveScroll: true, onFinish: () => setState((s) => ({ ...s, busy: false })) });
        } catch {
            setState({ busy: false, message: '', ratio: 0, error: 'Non sono riuscito a leggere la scansione su questo dispositivo. Riprova da un computer o inserisci i dati a mano.' });
        }
    }

    return (
        <Card title="Leggi la scansione">
            <p className="text-sm text-neutral-700">
                {again ? 'Se i dati proposti sono pochi, puoi leggere il documento come scansione. ' : ''}
                La lettura avviene qui, sul tuo dispositivo: il documento non viene inviato a nessuno. Ci vogliono da 10 a 40 secondi.
            </p>
            {state.busy ? (
                <div className="mt-3" role="status">
                    <div className="h-2 overflow-hidden rounded bg-neutral-100">
                        <div className="h-2 rounded bg-brand-700 transition-all" style={{ width: `${Math.round(state.ratio * 100)}%` }} />
                    </div>
                    <p className="mt-1 text-xs text-neutral-600">{state.message}</p>
                </div>
            ) : (
                <Button type="button" className="mt-3" onClick={run}>
                    Leggi la scansione
                </Button>
            )}
            {state.error && <p className="mt-2 text-sm text-red-700">{state.error}</p>}
        </Card>
    );
}
