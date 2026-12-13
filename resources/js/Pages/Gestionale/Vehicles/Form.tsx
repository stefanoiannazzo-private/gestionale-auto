import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import DuplicatesWarning from '../../../Components/DuplicatesWarning';
import { Button, Card, Field, Select, Textarea, cx } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../../types';

type Option = { value: string; label: string };
type Catalog = Record<'car' | 'motorcycle', Array<{ name: string; models: string[] }>>;
type VehicleData = {
    id: number;
    title: string | null;
    type: string;
    make: string | null;
    model: string | null;
    version: string | null;
    plate: string | null;
    vin: string | null;
    color: string | null;
    fuel: string | null;
    displacement_cc: number | null;
    registration_year: number | null;
    registration_month: number | null;
    gearbox: string | null;
    power_kw: number | null;
    body_type: string | null;
    doors: number | null;
    seats: number | null;
    emission_class: string | null;
    features: string;
    mileage_km: number | null;
    public_description: string | null;
    base_price: string;
    internal_notes: string | null;
    purchase_date: string | null;
    purchase_price: string | null;
};
type Props = {
    vehicle: VehicleData | null;
    catalog: Catalog;
    options: { types: Option[]; fuels: Option[]; gearboxes: Option[]; carBodies: Option[]; motoCategories: Option[]; emissionClasses: string[] };
    canEconomics: boolean;
};

const MONTHS = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
const str = (v: string | number | null | undefined) => (v === null || v === undefined ? '' : String(v));

export default function Form({ vehicle, catalog, options, canEconomics }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/veicoli`;
    const form = useForm({
        type: vehicle?.type ?? 'car',
        make: str(vehicle?.make),
        model: str(vehicle?.model),
        version: str(vehicle?.version),
        plate: str(vehicle?.plate),
        vin: str(vehicle?.vin),
        color: str(vehicle?.color),
        fuel: str(vehicle?.fuel),
        displacement_cc: str(vehicle?.displacement_cc),
        registration_year: str(vehicle?.registration_year),
        registration_month: str(vehicle?.registration_month),
        gearbox: str(vehicle?.gearbox),
        power_kw: str(vehicle?.power_kw),
        body_type: str(vehicle?.body_type),
        doors: str(vehicle?.doors),
        seats: str(vehicle?.seats),
        emission_class: str(vehicle?.emission_class),
        features: vehicle?.features ?? '',
        mileage_km: str(vehicle?.mileage_km),
        title: str(vehicle?.title),
        public_description: str(vehicle?.public_description),
        base_price: vehicle?.base_price ?? '',
        internal_notes: str(vehicle?.internal_notes),
        purchase_date: str(vehicle?.purchase_date),
        purchase_price: str(vehicle?.purchase_price),
        confirm_duplicates: false,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const d = form.data;
    const isCar = d.type === 'car';
    const makes = catalog[isCar ? 'car' : 'motorcycle'] ?? [];
    const models = makes.find((m) => m.name.toLowerCase() === d.make.trim().toLowerCase())?.models ?? [];
    const cv = d.power_kw && Number(d.power_kw) > 0 ? Math.round(Number(d.power_kw) * 1.35962) : null;

    function submit(e: FormEvent) {
        e.preventDefault();
        if (vehicle) form.put(`${base}/${vehicle.id}`, { preserveScroll: true });
        else form.post(base, { preserveScroll: true });
    }

    type Key = keyof typeof d;
    const text = (key: Key) => ({
        value: d[key] as string,
        onChange: (e: { target: { value: string } }) => form.setData(key, e.target.value as never),
        error: errors[key],
    });
    const select = (key: Key, opts: Option[], empty = '—') => ({
        value: d[key] as string,
        onChange: (e: { target: { value: string } }) => form.setData(key, e.target.value as never),
        error: errors[key],
        options: [{ value: '', label: empty }, ...opts],
    });

    const pageTitle = vehicle ? `Modifica ${vehicle.title ?? 'veicolo'}` : 'Nuovo veicolo';

    return (
        <GestionaleLayout title={pageTitle}>
            <Head title={pageTitle} />
            <form onSubmit={submit} className="space-y-6" noValidate>
                <p className="rounded-md border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-950">
                    Puoi salvare anche una scheda incompleta: resta in bozza e il gestionale ti indica cosa manca prima della pubblicazione. Nessun salvataggio pubblica il veicolo.
                </p>

                <DuplicatesWarning
                    raw={errors.duplicates}
                    baseUrl={base}
                    confirmed={d.confirm_duplicates}
                    onConfirm={(v) => form.setData('confirm_duplicates', v)}
                    title="Esiste già un veicolo con questa targa"
                    confirmLabel="È un veicolo diverso: registra comunque"
                />
                {errors.vin_conflict && (
                    <div role="alert" className="rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900">
                        Questo telaio appartiene a un veicolo già registrato.{' '}
                        <Link href={`${base}/${errors.vin_conflict}`} className="font-semibold underline">
                            Apri la scheda esistente
                        </Link>{' '}
                        invece di crearne un doppione.
                    </div>
                )}

                <Card title="Tipo di veicolo">
                    <fieldset>
                        <legend className="sr-only">Tipo di veicolo</legend>
                        <div className="flex gap-3">
                            {options.types.map((o) => (
                                <label
                                    key={o.value}
                                    className={cx(
                                        'cursor-pointer rounded-md border px-4 py-2 text-sm font-medium',
                                        d.type === o.value ? 'border-brand-700 bg-brand-50 text-brand-800' : 'border-neutral-300',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name="type"
                                        value={o.value}
                                        checked={d.type === o.value}
                                        onChange={() => form.setData((prev) => ({ ...prev, type: o.value, body_type: '' }))}
                                        className="sr-only"
                                    />
                                    {o.label}
                                </label>
                            ))}
                        </div>
                    </fieldset>
                </Card>

                <Card title="Identificazione">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="Marca" required list="makes-list" autoComplete="off" hint="Scegli dall'elenco o scrivi una marca nuova." {...text('make')} />
                        <datalist id="makes-list">
                            {makes.map((m) => (
                                <option key={m.name} value={m.name} />
                            ))}
                        </datalist>
                        <Field label="Modello" list="models-list" autoComplete="off" {...text('model')} />
                        <datalist id="models-list">
                            {models.map((m) => (
                                <option key={m} value={m} />
                            ))}
                        </datalist>
                        <Field label="Versione / allestimento" {...text('version')} />
                        <Field label="Targa" autoComplete="off" hint="Lascia vuoto se non ancora nota." {...text('plate')} />
                        <Field label="Telaio (VIN)" autoComplete="off" hint="Anche formati non a 17 caratteri (veicoli storici)." className="sm:col-span-2" {...text('vin')} />
                    </div>
                    <p className="mt-3 text-xs text-neutral-500">Targa e telaio restano privati: non compaiono sul sito né negli annunci.</p>
                </Card>

                <Card title="Caratteristiche">
                    <div className="grid gap-4 sm:grid-cols-4">
                        <Field label="Anno immatricolazione" inputMode="numeric" {...text('registration_year')} />
                        <Select label="Mese" {...select('registration_month', MONTHS.map((m, i) => ({ value: String(i + 1), label: m })), 'Non noto')} />
                        <Field label="Chilometri" inputMode="numeric" {...text('mileage_km')} />
                        <Select label="Alimentazione" {...select('fuel', options.fuels)} />
                        <Select label="Cambio" {...select('gearbox', options.gearboxes)} />
                        <Field label="Cilindrata (cm³)" inputMode="numeric" {...text('displacement_cc')} />
                        <Field label="Potenza (kW)" inputMode="numeric" hint={cv ? `Pari a circa ${cv} CV` : undefined} {...text('power_kw')} />
                        <Field label="Colore" {...text('color')} />
                        <Select label={isCar ? 'Carrozzeria' : 'Categoria'} {...select('body_type', isCar ? options.carBodies : options.motoCategories)} />
                        {isCar && <Field label="Porte" inputMode="numeric" {...text('doors')} />}
                        {isCar && <Field label="Posti" inputMode="numeric" {...text('seats')} />}
                        <Select label="Classe emissioni" {...select('emission_class', options.emissionClasses.map((c) => ({ value: c, label: c })))} />
                    </div>
                    <Textarea
                        label="Optional e dotazioni"
                        hint="Uno per riga. Compaiono nell'annuncio."
                        rows={4}
                        className="mt-4"
                        value={d.features}
                        onChange={(e) => form.setData('features', e.target.value)}
                        error={errors.features}
                    />
                </Card>

                {canEconomics && (
                    <Card title="Acquisto">
                        <div className="grid gap-4 sm:grid-cols-3">
                            <Field label="Data di acquisto" type="date" {...text('purchase_date')} />
                            <Field label="Prezzo di acquisto (€)" inputMode="decimal" hint="Importo pagato, registrato così com'è: nessuna IVA aggiunta." {...text('purchase_price')} />
                        </div>
                        <p className="mt-3 text-xs text-neutral-500">Dati riservati: visibili solo a chi ha il permesso sui dati economici. Il documento di acquisto si carica dalla scheda del veicolo.</p>
                    </Card>
                )}

                <Card title="Annuncio">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="Titolo dell'annuncio" className="sm:col-span-2" hint="Se vuoto, nel gestionale si usa marca, modello e versione." {...text('title')} />
                        <Field label="Prezzo di pubblicazione (€)" inputMode="decimal" hint="Prezzo base; quelli per canale arrivano con la Fase 8." {...text('base_price')} />
                    </div>
                    <Textarea
                        label="Descrizione pubblica"
                        rows={6}
                        className="mt-4"
                        value={d.public_description}
                        onChange={(e) => form.setData('public_description', e.target.value)}
                        error={errors.public_description}
                    />
                </Card>

                <Card title="Note interne">
                    <Textarea
                        label="Note"
                        hint="Visibili solo nel gestionale, mai sul sito o sui portali."
                        rows={3}
                        value={d.internal_notes}
                        onChange={(e) => form.setData('internal_notes', e.target.value)}
                        error={errors.internal_notes}
                    />
                </Card>

                <div className="flex items-center gap-3">
                    <Button type="submit" disabled={form.processing}>
                        {vehicle ? 'Salva modifiche' : 'Registra veicolo'}
                    </Button>
                    <Link href={vehicle ? `${base}/${vehicle.id}` : base} className="text-sm text-neutral-600 hover:underline">
                        Annulla
                    </Link>
                </div>
            </form>
        </GestionaleLayout>
    );
}
