import { Link, router, useForm } from '@inertiajs/react';
import { useRef, useState, type FormEvent } from 'react';
import { TrashIcon } from './ConfirmDialog';
import { Button, Card, Field, formatDateTime } from './ui';

type AccessoryRow = { description: string; amount: string };

/** "1.250,50" / "1250.5" / "80" → centesimi; null se vuoto o non valido (il controllo vero lo fa il server). */
function toCents(v: string): number | null {
    const t = v.replace(/[\s€]/g, '');
    if (t === '') return null;
    let n: string;
    if (t.includes(',')) n = t.replace(/\./g, '').replace(',', '.');
    else if (/^\d{1,3}(\.\d{3})+$/.test(t)) n = t.replace(/\./g, '');
    else n = t;
    if (!/^\d+(\.\d{1,2})?$/.test(n)) return null;
    return Math.round(parseFloat(n) * 100);
}

function euro(cents: number): string {
    return '€ ' + (cents / 100).toLocaleString('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export type ContractPanelData = {
    terms: {
        accessories: AccessoryRow[];
        transfer_fee: string;
        consulting: string;
        trade_in_description: string | null;
        trade_in_value: string;
        deposit: string;
    };
    totals: {
        price: string | null;
        total: string | null;
        balance: string | null;
        listing_total: string | null;
    };
    blocking: string[];
    warnings: string[];
    condition_report_url: string;
    customer_url: string | null;
    contract: {
        generated_at: string | null;
        generated_by: string | null;
        total: string | null;
        view_url: string | null;
        download_url: string | null;
        signed: boolean;
        signed_at: string | null;
        signed_view_url: string | null;
        signed_download_url: string | null;
    } | null;
    editable: boolean;
    can_upload: boolean;
};

const linkBtn = 'inline-block rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold hover:bg-neutral-100';

/**
 * Sezione Contratto della pratica: voci economiche (consulenza esente IVA inclusa),
 * generazione del PDF (proposta d'acquisto + stato d'uso), copia firmata.
 */
export function ContractPanel({ base, data, limits }: { base: string; data: ContractPanelData; limits: { max_mb: number; formats: string } }) {
    const c = data.contract;
    const [busy, setBusy] = useState(false);
    const form = useForm<{
        accessories: AccessoryRow[];
        transfer_fee: string;
        consulting: string;
        trade_in_description: string;
        trade_in_value: string;
        deposit: string;
    }>({
        accessories: data.terms.accessories.length > 0 ? data.terms.accessories : [{ description: '', amount: '' }],
        transfer_fee: data.terms.transfer_fee,
        consulting: data.terms.consulting,
        trade_in_description: data.terms.trade_in_description ?? '',
        trade_in_value: data.terms.trade_in_value,
        deposit: data.terms.deposit,
    });
    const e = form.errors as Record<string, string | undefined>;
    const ro = !data.editable;
    const rows = form.data.accessories;

    function setRow(i: number, key: keyof AccessoryRow, value: string) {
        form.setData('accessories', rows.map((r, j) => (j === i ? { ...r, [key]: value } : r)));
    }
    function addRow() {
        form.setData('accessories', [...rows, { description: '', amount: '' }]);
    }
    function removeRow(i: number) {
        const next = rows.filter((_, j) => j !== i);
        form.setData('accessories', next.length > 0 ? next : [{ description: '', amount: '' }]);
    }

    function save(ev: FormEvent) {
        ev.preventDefault();
        form.put(`${base}/contratto/voci`, { preserveScroll: true });
    }
    function generate() {
        setBusy(true);
        // Salva prima le voci se sono cambiate, poi genera.
        const go = () => router.post(`${base}/contratto`, {}, { preserveScroll: true, onFinish: () => setBusy(false) });
        if (form.isDirty) {
            form.put(`${base}/contratto/voci`, {
                preserveScroll: true,
                onSuccess: go,
                onError: () => setBusy(false),
            });
        } else {
            go();
        }
    }

    return (
        <Card title="Contratto">
            <form onSubmit={save} noValidate>
                <div className="grid gap-4 sm:grid-cols-3">
                    <div className="rounded-md bg-neutral-50 px-3 py-2 text-sm">
                        <p className="text-neutral-600">Prezzo veicolo</p>
                        <p className="font-semibold">{data.totals.price ?? 'da indicare nella pratica'}</p>
                    </div>
                    <Field
                        label="Consulenza (€, esente IVA)"
                        hint="Si aggiunge al prezzo di vendita."
                        inputMode="decimal"
                        value={form.data.consulting}
                        onChange={(x) => form.setData('consulting', x.target.value)}
                        error={e.consulting}
                        disabled={ro}
                    />
                    <Field label="Voltura (€)" inputMode="decimal" value={form.data.transfer_fee} onChange={(x) => form.setData('transfer_fee', x.target.value)} error={e.transfer_fee} disabled={ro} />
                    <fieldset className="sm:col-span-3">
                        <legend className="text-sm font-medium text-neutral-800">Accessori</legend>
                        <p className="text-xs text-neutral-500">Uno per riga: descrizione (facoltativa) e importo. Si sommano nel totale.</p>
                        <div className="mt-2 space-y-3">
                            {rows.map((row, i) => (
                                <div key={i} className="grid grid-cols-[1fr_auto] items-end gap-3 sm:grid-cols-3">
                                    <div className="col-span-2 sm:col-span-2">
                                        <Field
                                            label={`Accessorio ${i + 1}`}
                                            placeholder="es. Tappetini, gancio traino…"
                                            value={row.description}
                                            onChange={(x) => setRow(i, 'description', x.target.value)}
                                            error={e[`accessories.${i}.description`]}
                                            disabled={ro}
                                        />
                                    </div>
                                    <div className="flex items-end gap-2">
                                        <Field
                                            className="flex-1"
                                            label="Importo (€)"
                                            inputMode="decimal"
                                            value={row.amount}
                                            onChange={(x) => setRow(i, 'amount', x.target.value)}
                                            error={e[`accessories.${i}.amount`]}
                                            disabled={ro}
                                        />
                                        {!ro && (rows.length > 1 || row.description !== '' || row.amount !== '') && (
                                            <button
                                                type="button"
                                                onClick={() => removeRow(i)}
                                                aria-label={`Togli accessorio ${i + 1}`}
                                                title="Togli questo accessorio"
                                                className="mb-0.5 rounded-md border border-neutral-300 bg-white p-2 text-neutral-600 hover:border-red-300 hover:bg-red-50 hover:text-red-700"
                                            >
                                                <TrashIcon className="h-5 w-5" />
                                            </button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                        {rows.filter((r) => r.amount.trim() !== '').length > 1 && (
                            <p className="mt-2 text-sm text-neutral-700">
                                Totale accessori: <strong>{euro(rows.reduce((sum, r) => sum + (toCents(r.amount) ?? 0), 0))}</strong>
                            </p>
                        )}
                        {e.accessories && <p className="mt-1 text-sm text-red-700">{e.accessories}</p>}
                        {!ro && (
                            <button type="button" onClick={addRow} className="mt-3 text-sm font-semibold text-neutral-900 underline underline-offset-2 hover:text-neutral-600">
                                + Aggiungi accessorio
                            </button>
                        )}
                    </fieldset>
                    <div className="sm:col-span-2">
                        <Field
                            label="Permuta"
                            hint="Veicolo ritirato, es. «Fiat Punto AB123CD»."
                            value={form.data.trade_in_description}
                            onChange={(x) => form.setData('trade_in_description', x.target.value)}
                            error={e.trade_in_description}
                            disabled={ro}
                        />
                    </div>
                    <Field
                        label="Valore permuta (€)"
                        hint="Si sottrae dal totale."
                        inputMode="decimal"
                        value={form.data.trade_in_value}
                        onChange={(x) => form.setData('trade_in_value', x.target.value)}
                        error={e.trade_in_value}
                        disabled={ro}
                    />
                    <Field label="Caparra confirmatoria (€)" inputMode="decimal" value={form.data.deposit} onChange={(x) => form.setData('deposit', x.target.value)} error={e.deposit} disabled={ro} />
                </div>
                <dl className="mt-4 grid gap-2 rounded-md border border-neutral-200 px-4 py-3 text-sm sm:grid-cols-3">
                    <div>
                        <dt className="text-neutral-600">Prezzo totale (prezzo + consulenza)</dt>
                        <dd className="font-semibold">{data.totals.listing_total ?? '—'}</dd>
                    </div>
                    <div>
                        <dt className="text-neutral-600">Totale contratto</dt>
                        <dd className="font-semibold">{data.totals.total ?? '—'}</dd>
                    </div>
                    <div>
                        <dt className="text-neutral-600">Da saldare prima della consegna</dt>
                        <dd className="font-semibold">{data.totals.balance ?? '—'}</dd>
                    </div>
                </dl>
                <p className="mt-1 text-xs text-neutral-500">Totale contratto = prezzo + accessori + voltura + consulenza − permuta. I totali si aggiornano dopo il salvataggio.</p>
                {!ro && (
                    <div className="mt-4">
                        <Button type="submit" variant="secondary" disabled={form.processing || !form.isDirty}>
                            Salva voci
                        </Button>
                    </div>
                )}
            </form>

            <div className="mt-6 border-t border-neutral-100 pt-5">
                {data.blocking.length > 0 && (
                    <div className="mb-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                        <p className="font-medium">Per generare il contratto manca:</p>
                        <ul className="mt-1 list-disc pl-5">
                            {data.blocking.map((m) => (
                                <li key={m}>
                                    {m}
                                    {m.startsWith('Stato') && (
                                        <>
                                            {' · '}
                                            <Link href={data.condition_report_url} className="font-semibold text-brand-800 hover:underline">
                                                compila lo stato d'uso
                                            </Link>
                                        </>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                {data.blocking.length === 0 && data.warnings.length > 0 && data.editable && (
                    <div className="mb-4 rounded-md border border-neutral-200 bg-neutral-50 px-4 py-3 text-sm text-neutral-800">
                        <p className="font-medium">Questi dati resteranno vuoti nel contratto:</p>
                        <p className="mt-1">{data.warnings.join(' · ')}</p>
                        {data.customer_url && (
                            <Link href={data.customer_url} className="mt-1 inline-block text-brand-800 hover:underline">
                                Completa la scheda del cliente
                            </Link>
                        )}
                    </div>
                )}

                {c ? (
                    <div className="space-y-4">
                        <div className="flex flex-wrap items-center gap-3">
                            <span className="text-sm">
                                <strong>Contratto generato</strong> il {formatDateTime(c.generated_at)}
                                {c.generated_by ? ` da ${c.generated_by}` : ''} · totale {c.total}
                            </span>
                        </div>
                        <div className="flex flex-wrap gap-3">
                            {c.view_url && (
                                <a href={c.view_url} target="_blank" rel="noopener" className={linkBtn}>
                                    Visualizza
                                </a>
                            )}
                            {c.download_url && (
                                <a href={c.download_url} className={linkBtn}>
                                    Scarica PDF
                                </a>
                            )}
                            {data.editable && (
                                <Button type="button" variant="secondary" disabled={busy || data.blocking.length > 0} onClick={generate}>
                                    Rigenera contratto
                                </Button>
                            )}
                        </div>
                        <SignedCopy base={base} contract={c} canUpload={data.can_upload} limits={limits} />
                    </div>
                ) : (
                    <div>
                        <p className="mb-3 text-sm text-neutral-700">Il contratto unisce la proposta d'acquisto con i dati di cliente e veicolo e lo stato d'uso del veicolo.</p>
                        <Button type="button" disabled={busy || data.blocking.length > 0 || !data.editable} onClick={generate}>
                            GENERA CONTRATTO
                        </Button>
                    </div>
                )}
            </div>
        </Card>
    );
}

function SignedCopy({ base, contract, canUpload, limits }: { base: string; contract: NonNullable<ContractPanelData['contract']>; canUpload: boolean; limits: { max_mb: number; formats: string } }) {
    const form = useForm<{ file: File | null }>({ file: null });
    const input = useRef<HTMLInputElement>(null);
    const [askRemove, setAskRemove] = useState(false);

    function submit(ev: FormEvent) {
        ev.preventDefault();
        form.post(`${base}/contratto/firmato`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                if (input.current) input.current.value = '';
            },
        });
    }

    if (contract.signed) {
        return (
            <div className="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-950">
                <p>
                    <strong>Contratto firmato caricato</strong> il {formatDateTime(contract.signed_at)}.
                </p>
                <div className="mt-2 flex flex-wrap items-center gap-4">
                    {contract.signed_view_url && (
                        <a href={contract.signed_view_url} target="_blank" rel="noopener" className="font-semibold text-brand-800 hover:underline">
                            Visualizza firmato
                        </a>
                    )}
                    {contract.signed_download_url && (
                        <a href={contract.signed_download_url} className="font-semibold text-brand-800 hover:underline">
                            Scarica firmato
                        </a>
                    )}
                    {askRemove ? (
                        <span className="flex gap-3">
                            <button
                                type="button"
                                className="font-semibold text-red-700"
                                onClick={() =>
                                    router.delete(`${base}/contratto/firmato`, {
                                        preserveScroll: true,
                                    })
                                }
                            >
                                Sì, rimuovi la copia firmata
                            </button>
                            <button type="button" onClick={() => setAskRemove(false)}>
                                No
                            </button>
                        </span>
                    ) : (
                        <button type="button" className="text-neutral-600 hover:text-red-700" onClick={() => setAskRemove(true)}>
                            Rimuovi copia firmata
                        </button>
                    )}
                </div>
            </div>
        );
    }
    if (!canUpload) return null;

    return (
        <form onSubmit={submit} className="rounded-md border border-neutral-200 px-4 py-3" noValidate>
            <p className="text-sm font-medium">Carica il contratto firmato</p>
            <p className="text-xs text-neutral-600">
                Scarica il PDF, fallo firmare al cliente e carica qui la scansione. {limits.formats} · massimo {limits.max_mb.toLocaleString('it-IT')} MB.
            </p>
            <div className="mt-2 flex flex-wrap items-center gap-3">
                <input ref={input} id="signed-file" type="file" accept="application/pdf,image/jpeg,image/png" className="sr-only" onChange={(x) => form.setData('file', x.target.files?.[0] ?? null)} />
                <label htmlFor="signed-file" className="cursor-pointer rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold hover:bg-neutral-100">
                    Scegli file
                </label>
                <span className="text-sm text-neutral-700">{form.data.file ? form.data.file.name : 'Nessun file scelto'}</span>
                <Button type="submit" disabled={form.processing || !form.data.file}>
                    Carica firmato
                </Button>
            </div>
            {form.errors.file && <p className="mt-1 text-sm text-red-700">{form.errors.file}</p>}
        </form>
    );
}
