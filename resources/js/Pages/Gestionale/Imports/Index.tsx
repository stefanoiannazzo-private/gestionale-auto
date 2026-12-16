import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useRef, type FormEvent } from 'react';
import { Button, Card, EmptyState, Pagination, StatusBadge, cx, formatDateTime } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { Paginated, SharedProps } from '../../../types';

type Row = {
    id: number;
    status: string;
    status_label: string;
    original_name: string;
    created_at: string;
    created_by: string | null;
    found: number;
    vehicle: { id: number; title: string } | null;
    layout: string | null;
    invoice: string | null;
};
type Option = { value: string; label: string };
type Props = {
    imports: Paginated<Row>;
    section: 'contratti' | 'fatture';
    sections: Option[];
    layouts: Option[];
    canInvoices: boolean;
    filters: { stato: string | null };
    statusOptions: Array<{ value: string; label: string }>;
    ocrActive: boolean;
    limits: { max_mb: number; formats: string };
};

export default function Index({ imports, section, sections, layouts, filters, statusOptions, ocrActive, limits }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/importazioni`;
    const invoices = section === 'fatture';
    // Il tipo si sceglie prima del file: con un solo layout è già selezionato.
    const form = useForm<{ files: File[]; layout: string; sezione: string }>({ files: [], layout: layouts.length === 1 ? layouts[0].value : '', sezione: section });
    const errors = form.errors as Record<string, string | undefined>;
    const fileError = errors.files ?? Object.entries(errors).find(([k]) => k.startsWith('files.'))?.[1];
    const input = useRef<HTMLInputElement>(null);

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(base, {
            forceFormData: true,
            onSuccess: () => {
                form.reset('files');
                if (input.current) input.current.value = '';
            },
        });
    }

    return (
        <GestionaleLayout title="Importa documento">
            <Head title="Importa documento" />
            <div className="space-y-6">
                <nav className="flex gap-1 border-b border-neutral-200" aria-label="Sezioni">
                    {sections.map((o) => (
                        <Link
                            key={o.value}
                            href={`${base}?sezione=${o.value}`}
                            className={cx(
                                '-mb-px border-b-2 px-4 py-2 text-sm font-semibold',
                                o.value === section ? 'border-brand-700 text-brand-800' : 'border-transparent text-neutral-600 hover:text-neutral-900',
                            )}
                            aria-current={o.value === section ? 'page' : undefined}
                        >
                            {o.label}
                        </Link>
                    ))}
                </nav>
                <Card title={invoices ? 'Carica una fattura fornitore' : 'Carica un contratto auto'}>
                    <p className="mb-4 text-sm text-neutral-700">
                        {invoices
                            ? 'La fattura resta privata nel gestionale. Le righe lette sono solo una proposta: le controlli e decidi tu quali registrare come spese sui veicoli. Nulla viene salvato senza la tua conferma.'
                            : 'Il documento resta privato nel gestionale. I dati letti sono solo una proposta: li controlli, li correggi e decidi tu se creare una scheda nuova o aggiornare quella esistente. Nulla viene salvato o pubblicato senza la tua conferma.'}
                    </p>
                    <div className="mb-4 space-y-1.5 rounded-md border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-950">
                        {invoices ? (
                            <>
                                <p>
                                    <strong>FI.BE. Ricambi:</strong> legge numero, data e totali della fattura e ogni riga (codice, descrizione, quantità, prezzo e IVA). Le righe sotto una targa vengono proposte come spese «Ricambi» sul veicolo con quella targa.
                                </p>
                                <p>Serve il PDF ricevuto dal fornitore: le scansioni e le foto delle fatture non si possono leggere.</p>
                            </>
                        ) : (
                            <>
                                <p>
                                    <strong>Contratto AUTO1:</strong> compila marca, modello, versione, telaio, targa, chilometri, prima immatricolazione, data di acquisto e prezzo di acquisto, cioè il totale del contratto con le commissioni AUTO1 comprese.
                                </p>
                                <p>Altro documento: vengono cercati solo telaio, targa, chilometri e data di immatricolazione, quando sono scritti in modo chiaro.</p>
                                <p>
                                    {ocrActive
                                        ? 'Scansioni e foto: vengono lette automaticamente. Controlla con attenzione i valori proposti.'
                                        : 'Scansioni e foto: dopo il caricamento premi «Leggi la scansione». La lettura avviene sul tuo dispositivo e il documento non viene inviato a nessuno.'}
                                </p>
                            </>
                        )}
                    </div>
                    <form onSubmit={submit} className="flex flex-wrap items-end gap-4" noValidate>
                        <div>
                            <label htmlFor="import-layout" className="mb-1 block text-sm font-medium">
                                {invoices ? 'Fornitore e layout della fattura' : 'Tipo di contratto'}
                            </label>
                            <select
                                id="import-layout"
                                value={form.data.layout}
                                onChange={(e) => form.setData('layout', e.target.value)}
                                className={cx('rounded-md border px-2.5 py-2 text-sm', errors.layout ? 'border-red-500' : 'border-neutral-300')}
                            >
                                <option value="">— Scegli —</option>
                                {layouts.map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.label}
                                    </option>
                                ))}
                            </select>
                            {errors.layout && <p className="mt-1 text-sm text-red-700">{errors.layout}</p>}
                        </div>
                        <div>
                            <div className="flex flex-wrap items-center gap-3">
                                <input
                                    ref={input}
                                    id="import-files"
                                    type="file"
                                    multiple
                                    accept={invoices ? 'application/pdf' : 'application/pdf,image/jpeg,image/png'}
                                    className="sr-only"
                                    onChange={(e) => form.setData('files', Array.from(e.target.files ?? []))}
                                />
                                <label htmlFor="import-files" className="cursor-pointer rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold hover:bg-neutral-100">
                                    Scegli file
                                </label>
                                <span className="text-sm text-neutral-700">{form.data.files.length === 0 ? 'Nessun file scelto' : form.data.files.map((f) => f.name).join(', ')}</span>
                            </div>
                            <p className="mt-1 text-xs text-neutral-500">
                                {invoices ? 'PDF' : limits.formats} · massimo {limits.max_mb.toLocaleString('it-IT')} MB per file
                            </p>
                            {fileError && <p className="mt-1 text-sm text-red-700">{fileError}</p>}
                        </div>
                        <Button type="submit" disabled={form.processing || form.data.files.length === 0 || form.data.layout === ''}>
                            Carica e leggi
                        </Button>
                    </form>
                </Card>

                <Card
                    title={invoices ? 'Fatture importate' : 'Contratti importati'}
                    actions={
                        <select
                            aria-label="Filtra per stato"
                            value={filters.stato ?? ''}
                            onChange={(e) => router.get(base, { sezione: section, stato: e.target.value || undefined }, { preserveState: true, replace: true })}
                            className="rounded-md border border-neutral-300 px-2 py-1 text-sm"
                        >
                            <option value="">Tutte</option>
                            {statusOptions.map((o) => (
                                <option key={o.value} value={o.value}>
                                    {o.label}
                                </option>
                            ))}
                        </select>
                    }
                >
                    {imports.data.length === 0 ? (
                        <EmptyState>{invoices ? 'Nessuna fattura importata.' : 'Nessun contratto importato.'}</EmptyState>
                    ) : (
                        <ul className="divide-y divide-neutral-100">
                            {imports.data.map((i) => (
                                <li key={i.id}>
                                    <Link href={`${base}/${i.id}`} className="flex flex-wrap items-center justify-between gap-3 py-3 hover:bg-neutral-50">
                                        <div className="min-w-0">
                                            <p className="truncate font-medium text-brand-800">{i.original_name}</p>
                                            <p className="text-xs text-neutral-600">
                                                {i.invoice ? `${i.invoice} · ` : ''}Importazione n. {i.id} · {formatDateTime(i.created_at)}
                                                {i.layout ? ` · ${i.layout}` : ''}
                                                {i.created_by ? ` · ${i.created_by}` : ''}
                                                {i.vehicle ? ` · ${i.vehicle.title}` : ''}
                                            </p>
                                        </div>
                                        <div className="flex flex-col items-start gap-1 sm:items-end">
                                            <StatusBadge status={i.status} label={i.status_label} />
                                            {['needs_review', 'failed'].includes(i.status) && (
                                                <span className="text-xs text-neutral-600">{invoices
                                                        ? i.found === 0
                                                            ? 'nessuna riga letta'
                                                            : i.found === 1
                                                              ? '1 riga letta'
                                                              : `${i.found} righe lette`
                                                        : i.found === 0
                                                          ? 'nessun dato letto'
                                                          : i.found === 1
                                                            ? '1 dato letto'
                                                            : `${i.found} dati letti`}</span>
                                            )}
                                        </div>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                    <Pagination meta={imports} />
                </Card>
            </div>
        </GestionaleLayout>
    );
}
