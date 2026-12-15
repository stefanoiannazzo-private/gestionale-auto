import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { QuickCustomerPanel, QuickVehiclePanel, type Catalog, type CreatedOption } from '../../../Components/QuickCreate';
import SearchPicker from '../../../Components/SearchPicker';
import { Button, Card, Field, Textarea } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../../types';

type Option = { value: string; label: string };
type Props = {
    sale: { id: number; version: number; stock_entry_id: string; customer_id: string; sale_date: string | null; final_price: string; notes: string | null } | null;
    preset: { stock_entry_id: string; customer_id: string };
    vehicles: Array<Option & { base_price: string | null }>;
    customers: Option[];
    /** Marche e modelli per creare un veicolo al volo; null senza il permesso veicoli. */
    catalog: Catalog | null;
};

export default function Form({ sale, preset, vehicles: initialVehicles, customers: initialCustomers, catalog }: Props) {
    const { gestionalePath, auth } = usePage<SharedProps>().props;
    const can = auth?.can ?? [];
    // Le voci create al volo si aggiungono agli elenchi senza ricaricare la pagina.
    const [vehicles, setVehicles] = useState(initialVehicles);
    const [customers, setCustomers] = useState(initialCustomers);
    const [newCustomer, setNewCustomer] = useState<string | null>(null);
    const [newVehicle, setNewVehicle] = useState<string | null>(null);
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

    function customerCreated(o: CreatedOption) {
        setCustomers((list) => [o, ...list.filter((c) => c.value !== o.value)]);
        form.setData('customer_id', o.value);
        setNewCustomer(null);
    }

    function vehicleCreated(o: CreatedOption) {
        setVehicles((list) => [{ value: o.value, label: o.label, base_price: o.base_price ?? null }, ...list.filter((v) => v.value !== o.value)]);
        form.setData('stock_entry_id', o.value);
        setNewVehicle(null);
    }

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
                    <p className="mb-4 text-sm text-neutral-600">Scrivi le prime lettere (marca, modello o targa del veicolo; nome, cognome o P.IVA del cliente) e scegli dall'elenco. Se manca, crealo al volo senza lasciare la pratica.</p>
                    <div className="grid gap-5 sm:grid-cols-2">
                        <SearchPicker
                            id="vehicle"
                            label="Veicolo"
                            value={d.stock_entry_id}
                            options={vehicles}
                            onChange={(v) => form.setData('stock_entry_id', v)}
                            error={e.stock_entry_id}
                            placeholder="+ Aggiungi veicolo…"
                            createLabel={can.includes('vehicles.manage') ? 'Crea nuovo veicolo' : undefined}
                            onCreate={can.includes('vehicles.manage') ? setNewVehicle : undefined}
                        />
                        <SearchPicker
                            id="customer"
                            label="Cliente"
                            value={d.customer_id}
                            options={customers}
                            onChange={(v) => form.setData('customer_id', v)}
                            error={e.customer_id}
                            placeholder="+ Aggiungi cliente…"
                            createLabel={can.includes('customers.manage') ? 'Crea nuovo cliente' : undefined}
                            onCreate={can.includes('customers.manage') ? setNewCustomer : undefined}
                        />
                    </div>
                </Card>
                {newCustomer !== null && (
                    <QuickCustomerPanel initialText={newCustomer} url={`${gestionalePath}/clienti`} customersUrl={`${gestionalePath}/clienti`} onClose={() => setNewCustomer(null)} onCreated={customerCreated} />
                )}
                {newVehicle !== null && <QuickVehiclePanel initialText={newVehicle} url={`${gestionalePath}/veicoli`} catalog={catalog} onClose={() => setNewVehicle(null)} onCreated={vehicleCreated} />}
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
