import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { VatPreview } from '../../../Components/costs';
import { Button, Card, Field, Select, cx } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../../types';

type Option = { value: string; label: string };
type Cost = { id: number; category: string; supplier_id: string; description: string | null; incurred_on: string | null; kind: string; amount: string; vat_mode: string; vat_rate_bp: string };
type Props = {
    vehicle: { id: number; title: string };
    cost: Cost | null;
    initialCategory: string;
    categories: Option[];
    kinds: Option[];
    suppliers: Option[];
    vatRates: Option[];
    defaultVatRate: string;
};

export default function Form({ vehicle, cost, initialCategory, categories, kinds, suppliers, vatRates, defaultVatRate }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/veicoli/${vehicle.id}`;
    const form = useForm({
        category: cost?.category ?? initialCategory,
        supplier_id: cost?.supplier_id ?? '',
        description: cost?.description ?? '',
        incurred_on: cost?.incurred_on ?? '',
        kind: cost?.kind ?? 'actual',
        amount: cost?.amount ?? '',
        vat_mode: cost?.vat_mode ?? 'plus_vat',
        vat_rate_bp: cost?.vat_rate_bp ?? defaultVatRate,
    });
    const d = form.data;
    const e = form.errors as Record<string, string | undefined>;
    const [confirmDelete, setConfirmDelete] = useState(false);

    function submit(ev: FormEvent) {
        ev.preventDefault();
        if (cost) form.put(`${base}/spese/${cost.id}`, { preserveScroll: true });
        else form.post(`${base}/spese`, { preserveScroll: true });
    }

    const title = cost ? 'Modifica spesa' : 'Nuova spesa';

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
                <Card title="Spesa">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Select label="Categoria" value={d.category} onChange={(x) => form.setData('category', x.target.value)} error={e.category} options={categories} />
                        <Select
                            label="Fornitore"
                            value={d.supplier_id}
                            onChange={(x) => form.setData('supplier_id', x.target.value)}
                            error={e.supplier_id}
                            options={[{ value: '', label: 'Non indicato' }, ...suppliers]}
                        />
                        <Field label="Data" type="date" value={d.incurred_on} onChange={(x) => form.setData('incurred_on', x.target.value)} error={e.incurred_on} />
                        <Field
                            label={d.category === 'other' ? 'Descrizione (obbligatoria per «Altro»)' : 'Descrizione'}
                            className="sm:col-span-3"
                            value={d.description}
                            onChange={(x) => form.setData('description', x.target.value)}
                            error={e.description}
                        />
                    </div>
                    <p className="mt-3 text-xs text-neutral-500">Le lavorazioni hanno il loro prezzo nella lavorazione stessa: non registrarle qui.</p>
                </Card>

                <Card title="Importo">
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
                        <Field label={d.vat_mode === 'plus_vat' ? 'Imponibile (€)' : 'Totale (€)'} inputMode="decimal" value={d.amount} onChange={(x) => form.setData('amount', x.target.value)} error={e.amount} />
                        {d.vat_mode === 'plus_vat' && <Select label="Aliquota IVA" value={d.vat_rate_bp} onChange={(x) => form.setData('vat_rate_bp', x.target.value)} error={e.vat_rate_bp} options={vatRates} />}
                        <Select label="Tipo di importo" value={d.kind} onChange={(x) => form.setData('kind', x.target.value)} error={e.kind} options={kinds} />
                    </div>
                    <div className="mt-3">
                        <VatPreview amount={d.amount} mode={d.vat_mode} rateBp={d.vat_rate_bp} />
                    </div>
                </Card>

                <div className="flex flex-wrap items-center gap-3">
                    <Button type="submit" disabled={form.processing}>
                        {cost ? 'Salva modifiche' : 'Registra spesa'}
                    </Button>
                    <Link href={`${base}#costi`} className="text-sm text-neutral-600 hover:underline">
                        Annulla
                    </Link>
                    {cost &&
                        (confirmDelete ? (
                            <span className="ml-auto flex gap-3 text-sm">
                                <button type="button" className="font-semibold text-red-700" onClick={() => router.delete(`${base}/spese/${cost.id}`)}>
                                    Conferma eliminazione
                                </button>
                                <button type="button" onClick={() => setConfirmDelete(false)}>
                                    Annulla
                                </button>
                            </span>
                        ) : (
                            <button type="button" className="ml-auto text-sm text-neutral-600 hover:text-red-700" onClick={() => setConfirmDelete(true)}>
                                Elimina spesa
                            </button>
                        ))}
                </div>
            </form>
        </GestionaleLayout>
    );
}
