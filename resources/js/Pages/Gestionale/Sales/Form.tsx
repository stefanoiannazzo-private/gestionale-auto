import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState, type FormEvent } from 'react';
import { Button, Card, Field, Textarea } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../../types';

type Option = { value: string; label: string };
type Props = {
    sale: { id: number; version: number; stock_entry_id: string; customer_id: string; sale_date: string | null; final_price: string; notes: string | null } | null;
    preset: { stock_entry_id: string; customer_id: string };
    vehicles: Array<Option & { base_price: string | null }>;
    customers: Option[];
};

/** Select con filtro testuale: utile con molti clienti o veicoli. */
function SearchSelect({ id, label, value, options, onChange, error, placeholder }: { id: string; label: string; value: string; options: Option[]; onChange: (v: string) => void; error?: string; placeholder: string }) {
    const [filter, setFilter] = useState('');
    const shown = useMemo(() => {
        const f = filter.trim().toLowerCase();
        const list = f ? options.filter((o) => o.label.toLowerCase().includes(f)) : options;
        // L'opzione scelta resta sempre visibile.
        return value && !list.some((o) => o.value === value) ? [...options.filter((o) => o.value === value), ...list] : list;
    }, [filter, options, value]);
    return (
        <div>
            <label htmlFor={id} className="block text-sm font-medium">
                {label}
            </label>
            <input
                type="search"
                aria-label={`Filtra ${label.toLowerCase()}`}
                value={filter}
                onChange={(e) => setFilter(e.target.value)}
                placeholder={placeholder}
                className="mt-1 w-full rounded-t-md border border-b-0 border-neutral-300 px-3 py-1.5 text-sm"
            />
            <select id={id} value={value} onChange={(e) => onChange(e.target.value)} size={Math.min(6, Math.max(3, shown.length + 1))} className="block w-full rounded-b-md border border-neutral-300 bg-white px-2 py-1 text-sm">
                <option value="">— Scegli —</option>
                {shown.map((o) => (
                    <option key={o.value} value={o.value}>
                        {o.label}
                    </option>
                ))}
            </select>
            {error && <p className="mt-1 text-sm text-red-700">{error}</p>}
        </div>
    );
}

export default function Form({ sale, preset, vehicles, customers }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/pratiche`;
    const form = useForm({
        stock_entry_id: sale?.stock_entry_id ?? preset.stock_entry_id,
        customer_id: sale?.customer_id ?? preset.customer_id,
        sale_date: sale?.sale_date ?? '',
        final_price: sale?.final_price ?? '',
        notes: sale?.notes ?? '',
        version: sale?.version ?? 0,
    });
    const d = form.data;
    const e = form.errors as Record<string, string | undefined>;
    const chosen = vehicles.find((v) => v.value === d.stock_entry_id);

    function submit(ev: FormEvent) {
        ev.preventDefault();
        if (sale) form.put(`${base}/${sale.id}`, { preserveScroll: true });
        else form.post(base, { preserveScroll: true });
    }

    const title = sale ? `Modifica pratica n. ${sale.id}` : 'Nuova pratica di vendita';

    return (
        <GestionaleLayout title={title}>
            <Head title={title} />
            <form onSubmit={submit} className="space-y-6" noValidate>
                <p className="rounded-md border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-950">
                    La pratica nasce in bozza: puoi completarla e caricare gli allegati con calma. Il veicolo risulta venduto solo quando confermi la pratica.
                </p>
                <Card title="Veicolo e cliente">
                    <div className="grid gap-5 sm:grid-cols-2">
                        <SearchSelect id="vehicle" label="Veicolo" value={d.stock_entry_id} options={vehicles} onChange={(v) => form.setData('stock_entry_id', v)} error={e.stock_entry_id} placeholder="Filtra per titolo o targa" />
                        <div>
                            <SearchSelect id="customer" label="Cliente" value={d.customer_id} options={customers} onChange={(v) => form.setData('customer_id', v)} error={e.customer_id} placeholder="Filtra per nome o P.IVA" />
                            <Link href={`${gestionalePath}/clienti/nuovo`} className="mt-1 inline-block text-xs text-brand-800 hover:underline">
                                Cliente non presente? Registralo
                            </Link>
                        </div>
                    </div>
                </Card>
                <Card title="Data e prezzo">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="Data di vendita" type="date" value={d.sale_date} onChange={(x) => form.setData('sale_date', x.target.value)} error={e.sale_date} />
                        <Field
                            label="Prezzo definitivo (€)"
                            inputMode="decimal"
                            value={d.final_price}
                            onChange={(x) => form.setData('final_price', x.target.value)}
                            error={e.final_price}
                            hint={chosen?.base_price ? `Prezzo di pubblicazione: ${chosen.base_price}` : undefined}
                        />
                    </div>
                    <p className="mt-3 text-xs text-neutral-500">Data e prezzo sono obbligatori per confermare, non per salvare la bozza. Nessun calcolo fiscale viene applicato.</p>
                </Card>
                <Card title="Note">
                    <Textarea label="Note interne" rows={3} value={d.notes} onChange={(x) => form.setData('notes', x.target.value)} error={e.notes} />
                </Card>
                <div className="flex items-center gap-3">
                    <Button type="submit" disabled={form.processing}>
                        {sale ? 'Salva bozza' : 'Crea pratica in bozza'}
                    </Button>
                    <Link href={sale ? `${base}/${sale.id}` : base} className="text-sm text-neutral-600 hover:underline">
                        Annulla
                    </Link>
                </div>
            </form>
        </GestionaleLayout>
    );
}
