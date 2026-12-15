import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { DeleteWork, VatPreview } from '../../../Components/costs';
import { Button, Card, Checkbox, Field, Select, Textarea, cx } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../../types';

type Option = { value: string; label: string };
type Work = {
    id: number;
    supplier_id: string;
    description: string;
    status: string;
    assigned_on: string | null;
    expected_release_on: string | null;
    completed_on: string | null;
    notes: string | null;
    price: string;
    vat_mode: string;
    vat_rate_bp: string;
    price_final: boolean;
};
type Props = { vehicle: { id: number; title: string }; work: Work | null; suppliers: Option[]; statusOptions: Option[]; vatRates: Option[]; defaultVatRate: string };

export default function Form({ vehicle, work, suppliers, statusOptions, vatRates, defaultVatRate }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/veicoli/${vehicle.id}`;
    const form = useForm({
        supplier_id: work?.supplier_id ?? '',
        description: work?.description ?? '',
        status: work?.status ?? 'to_start',
        assigned_on: work?.assigned_on ?? '',
        expected_release_on: work?.expected_release_on ?? '',
        completed_on: work?.completed_on ?? '',
        notes: work?.notes ?? '',
        price: work?.price ?? '',
        vat_mode: work?.vat_mode ?? 'plus_vat',
        vat_rate_bp: work?.vat_rate_bp ?? defaultVatRate,
        price_final: work?.price_final ?? false,
    });
    const d = form.data;
    const e = form.errors as Record<string, string | undefined>;

    function submit(ev: FormEvent) {
        ev.preventDefault();
        if (work) form.put(`${base}/lavorazioni/${work.id}`, { preserveScroll: true });
        else form.post(`${base}/lavorazioni`, { preserveScroll: true });
    }

    const title = work ? 'Modifica lavorazione' : 'Nuova lavorazione';

    return (
        <GestionaleLayout title={title}>
            <Head title={title} />
            <p className="-mt-3 mb-5 text-sm text-neutral-600">
                Veicolo:{' '}
                <Link href={`${base}#costi`} className="font-medium text-brand-800 hover:underline">
                    {vehicle.title}
                </Link>
            </p>
            <form onSubmit={submit} className="space-y-6" noValidate>
                <Card title="Lavorazione">
                    <div className="grid gap-4 sm:grid-cols-2">
                        {suppliers.length === 0 ? (
                            <p className="text-sm text-amber-900 sm:col-span-2">
                                Nessun fornitore registrato.{' '}
                                <Link href={`${gestionalePath}/fornitori/nuovo`} className="font-medium underline">
                                    Registra prima il fornitore
                                </Link>
                                .
                            </p>
                        ) : (
                            <Select label="Fornitore" value={d.supplier_id} onChange={(x) => form.setData('supplier_id', x.target.value)} error={e.supplier_id} options={[{ value: '', label: 'Scegli…' }, ...suppliers]} />
                        )}
                        <Select label="Stato" value={d.status} onChange={(x) => form.setData('status', x.target.value)} error={e.status} options={statusOptions} />
                        <Field label="Descrizione" className="sm:col-span-2" value={d.description} onChange={(x) => form.setData('description', x.target.value)} error={e.description} />
                    </div>
                </Card>

                <Card title="Date">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="Affidamento" type="date" value={d.assigned_on} onChange={(x) => form.setData('assigned_on', x.target.value)} error={e.assigned_on} />
                        <Field
                            label="Rilascio previsto del veicolo"
                            type="date"
                            value={d.expected_release_on}
                            onChange={(x) => form.setData('expected_release_on', x.target.value)}
                            error={e.expected_release_on}
                            hint={d.status === 'in_progress' && !d.expected_release_on ? 'Per una lavorazione in corso indicala appena la conosci: resta segnalata come mancante.' : undefined}
                        />
                        <Field
                            label="Completamento effettivo"
                            type="date"
                            value={d.completed_on}
                            onChange={(x) => form.setData('completed_on', x.target.value)}
                            error={e.completed_on}
                            hint={d.status === 'completed' && !d.completed_on ? 'Indicala se la conosci.' : undefined}
                        />
                    </div>
                </Card>

                <Card title="Prezzo">
                    <fieldset className="mb-4">
                        <legend className="mb-2 text-sm font-medium">Come inserisci l'importo</legend>
                        <div className="flex flex-wrap gap-3">
                            {[
                                { v: 'plus_vat', l: 'Costo + IVA', h: "inserisci l'imponibile" },
                                { v: 'no_vat', l: 'Costo senza IVA', h: "l'importo è il totale" },
                            ].map((o) => (
                                <label key={o.v} className={cx('cursor-pointer rounded-md border px-4 py-2 text-sm', d.vat_mode === o.v ? 'border-brand-700 bg-brand-50 text-brand-800' : 'border-neutral-300')}>
                                    <input type="radio" name="vat_mode" value={o.v} checked={d.vat_mode === o.v} onChange={() => form.setData('vat_mode', o.v)} className="sr-only" />
                                    <span className="font-medium">{o.l}</span> <span className="text-xs text-neutral-600">· {o.h}</span>
                                </label>
                            ))}
                        </div>
                    </fieldset>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field
                            label={d.vat_mode === 'plus_vat' ? 'Imponibile (€)' : 'Totale (€)'}
                            inputMode="decimal"
                            value={d.price}
                            onChange={(x) => form.setData('price', x.target.value)}
                            error={e.price}
                            hint="Lascia vuoto se il prezzo non è ancora noto."
                        />
                        {d.vat_mode === 'plus_vat' && <Select label="Aliquota IVA" value={d.vat_rate_bp} onChange={(x) => form.setData('vat_rate_bp', x.target.value)} error={e.vat_rate_bp} options={vatRates} />}
                    </div>
                    <div className="mt-3">
                        <VatPreview amount={d.price} mode={d.vat_mode} rateBp={d.vat_rate_bp} />
                    </div>
                    <div className="mt-4">
                        <Checkbox
                            label="Prezzo definitivo (consuntivo)"
                            hint="Se non spunti, l'importo resta una stima e nel riepilogo è tenuto separato dai costi consuntivi."
                            checked={d.price_final}
                            onChange={(v) => form.setData('price_final', v)}
                        />
                    </div>
                    <p className="mt-3 text-xs text-neutral-500">Questo importo è l'unica voce di costo della lavorazione: non va registrato di nuovo come spesa.</p>
                </Card>

                <Card title="Note">
                    <Textarea label="Note interne" rows={3} value={d.notes} onChange={(x) => form.setData('notes', x.target.value)} error={e.notes} />
                </Card>

                <div className="flex items-center gap-3">
                    <Button type="submit" disabled={form.processing || suppliers.length === 0}>
                        {work ? 'Salva modifiche' : 'Registra lavorazione'}
                    </Button>
                    <Link href={`${base}#costi`} className="text-sm text-neutral-600 hover:underline">
                        Annulla
                    </Link>
                    {work && (
                        <span className="ml-auto">
                            <DeleteWork work={{ id: work.id, stock_entry_id: vehicle.id, description: work.description, vehicleLabel: vehicle.title }} base={gestionalePath} variant="button" />
                        </span>
                    )}
                </div>
            </form>
        </GestionaleLayout>
    );
}
