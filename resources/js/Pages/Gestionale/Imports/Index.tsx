import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useRef, type FormEvent } from 'react';
import { Button, Card, EmptyState, Pagination, StatusBadge, formatDateTime } from '../../../Components/ui';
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
};
type Props = {
    imports: Paginated<Row>;
    filters: { stato: string | null };
    statusOptions: Array<{ value: string; label: string }>;
    ocrActive: boolean;
    limits: { max_mb: number; formats: string };
};

export default function Index({ imports, filters, statusOptions, ocrActive, limits }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/importazioni`;
    const form = useForm<{ files: File[] }>({ files: [] });
    const errors = form.errors as Record<string, string | undefined>;
    const fileError = errors.files ?? Object.entries(errors).find(([k]) => k.startsWith('files.'))?.[1];
    const input = useRef<HTMLInputElement>(null);

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(base, {
            forceFormData: true,
            onSuccess: () => {
                form.reset();
                if (input.current) input.current.value = '';
            },
        });
    }

    return (
        <GestionaleLayout title="Importa documento di acquisto">
            <Head title="Importa documento" />
            <div className="space-y-6">
                <Card title="Carica un documento">
                    <p className="mb-4 text-sm text-neutral-700">
                        Il documento resta privato nel gestionale. I dati letti sono solo una proposta: li controlli, li correggi e decidi tu se creare una scheda nuova o aggiornare quella esistente. Nulla viene salvato o pubblicato senza la tua conferma.
                    </p>
                    <div className="mb-4 space-y-1.5 rounded-md border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-950">
                        <p>
                            <strong>Contratto AUTO1:</strong> viene riconosciuto da solo. Compila marca, modello, versione, telaio, targa, chilometri, prima immatricolazione, data di acquisto e prezzo di acquisto, cioè il totale del contratto con le commissioni AUTO1 comprese.
                        </p>
                        <p>Altri documenti: vengono cercati solo telaio, targa, chilometri e data di immatricolazione, quando sono scritti in modo chiaro.</p>
                        <p>
                            {ocrActive
                                ? 'Scansioni e foto: vengono lette automaticamente. Controlla con attenzione i valori proposti.'
                                : 'Scansioni e foto: dopo il caricamento premi «Leggi la scansione». La lettura avviene sul tuo dispositivo e il documento non viene inviato a nessuno.'}
                        </p>
                    </div>
                    <form onSubmit={submit} className="flex flex-wrap items-end gap-4" noValidate>
                        <div>
                            <div className="flex flex-wrap items-center gap-3">
                                <input ref={input} id="import-files" type="file" multiple accept="application/pdf,image/jpeg,image/png" className="sr-only" onChange={(e) => form.setData('files', Array.from(e.target.files ?? []))} />
                                <label htmlFor="import-files" className="cursor-pointer rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold hover:bg-neutral-100">
                                    Scegli file
                                </label>
                                <span className="text-sm text-neutral-700">{form.data.files.length === 0 ? 'Nessun file scelto' : form.data.files.map((f) => f.name).join(', ')}</span>
                            </div>
                            <p className="mt-1 text-xs text-neutral-500">
                                {limits.formats} · massimo {limits.max_mb.toLocaleString('it-IT')} MB per file
                            </p>
                            {fileError && <p className="mt-1 text-sm text-red-700">{fileError}</p>}
                        </div>
                        <Button type="submit" disabled={form.processing || form.data.files.length === 0}>
                            Carica e leggi
                        </Button>
                    </form>
                </Card>

                <Card
                    title="Importazioni"
                    actions={
                        <select
                            aria-label="Filtra per stato"
                            value={filters.stato ?? ''}
                            onChange={(e) => router.get(base, { stato: e.target.value || undefined }, { preserveState: true, replace: true })}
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
                        <EmptyState>Nessuna importazione.</EmptyState>
                    ) : (
                        <ul className="divide-y divide-neutral-100">
                            {imports.data.map((i) => (
                                <li key={i.id}>
                                    <Link href={`${base}/${i.id}`} className="flex flex-wrap items-center justify-between gap-3 py-3 hover:bg-neutral-50">
                                        <div className="min-w-0">
                                            <p className="truncate font-medium text-brand-800">{i.original_name}</p>
                                            <p className="text-xs text-neutral-600">
                                                Importazione n. {i.id} · {formatDateTime(i.created_at)}
                                                {i.created_by ? ` · ${i.created_by}` : ''}
                                                {i.vehicle ? ` · ${i.vehicle.title}` : ''}
                                            </p>
                                        </div>
                                        <div className="flex flex-col items-start gap-1 sm:items-end">
                                            <StatusBadge status={i.status} label={i.status_label} />
                                            {['needs_review', 'failed'].includes(i.status) && (
                                                <span className="text-xs text-neutral-600">{i.found === 0 ? 'nessun dato letto' : i.found === 1 ? '1 dato letto' : `${i.found} dati letti`}</span>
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
