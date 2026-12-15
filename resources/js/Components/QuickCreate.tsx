import { useCallback, useState, type ReactNode } from 'react';
import AddressFields, { emptyAddress, type Address } from './AddressFields';
import DuplicatesWarning from './DuplicatesWarning';
import SidePanel, { FormError, postJson, type FieldErrors } from './SidePanel';
import { Checkbox, Field, Textarea, cx } from './ui';

export type CreatedOption = { value: string; label: string; base_price?: string | null };
export type Catalog = Record<'car' | 'motorcycle', Array<{ name: string; models: string[] }>>;

function Section({ title, children, hint }: { title: string; hint?: string; children: ReactNode }) {
    return (
        <section>
            <h3 className="text-sm font-semibold uppercase tracking-wide text-neutral-600">{title}</h3>
            {hint && <p className="mt-0.5 text-xs text-neutral-500">{hint}</p>}
            <div className="mt-3">{children}</div>
        </section>
    );
}

function Toggle({ value, options, onChange, label }: { value: string; options: Array<{ v: string; l: string }>; onChange: (v: string) => void; label: string }) {
    return (
        <fieldset>
            <legend className="sr-only">{label}</legend>
            <div className="flex gap-3">
                {options.map((o) => (
                    <label
                        key={o.v}
                        className={cx('cursor-pointer rounded-md border px-4 py-2 text-sm font-medium', value === o.v ? 'border-brand-700 bg-brand-50 text-brand-800' : 'border-neutral-300')}
                    >
                        <input type="radio" value={o.v} checked={value === o.v} onChange={() => onChange(o.v)} className="sr-only" />
                        {o.l}
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

/** Porta in vista il primo campo con errore (o l'avviso in alto). */
function showFirstError() {
    setTimeout(() => document.querySelector('[role=dialog] [role=alert], [role=dialog] [aria-invalid="true"]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 0);
}

const cap = (w: string) => (w ? w.charAt(0).toUpperCase() + w.slice(1) : w);

/* ------------------------------------------------------------------ Cliente */

type CustomerDraft = {
    kind: string;
    first_name: string;
    last_name: string;
    company_name: string;
    contact_name: string;
    vat_number: string;
    tax_code: string;
    birth_place: string;
    birth_date: string;
    email: string;
    phone: string;
    domicile_same_as_residence: boolean;
    notes: string;
    address: Address;
    domicile: Address;
    confirm_duplicates: boolean;
};

/** Dal testo cercato ricava i primi campi: «Rossi Mario» → cognome Rossi, nome Mario; 11 cifre → azienda con P.IVA. */
export function customerFromText(text: string): CustomerDraft {
    const t = text.trim();
    const base: CustomerDraft = {
        kind: 'private',
        first_name: '',
        last_name: '',
        company_name: '',
        contact_name: '',
        vat_number: '',
        tax_code: '',
        birth_place: '',
        birth_date: '',
        email: '',
        phone: '',
        domicile_same_as_residence: true,
        notes: '',
        address: emptyAddress(),
        domicile: emptyAddress(),
        confirm_duplicates: false,
    };
    const compact = t.replace(/\s+/g, '').toUpperCase();
    if (/^(IT)?\d{11}$/.test(compact)) return { ...base, kind: 'company', vat_number: compact.replace(/^IT/, '') };
    if (/^[A-Z]{6}\d{2}[A-Z]\d{2}[A-Z]\d{3}[A-Z]$/.test(compact)) return { ...base, tax_code: compact };
    if (/\b(s\.?r\.?l\.?s?|s\.?p\.?a\.?|s\.?n\.?c\.?|s\.?a\.?s\.?|srl|spa|snc|sas)\b/i.test(t)) return { ...base, kind: 'company', company_name: t };
    const [last = '', ...first] = t.split(/\s+/);
    return { ...base, last_name: cap(last), first_name: first.map(cap).join(' '), company_name: t };
}

export function QuickCustomerPanel({
    initialText,
    url,
    customersUrl,
    onClose,
    onCreated,
}: {
    initialText: string | null;
    url: string;
    customersUrl: string;
    onClose: () => void;
    onCreated: (o: CreatedOption) => void;
}) {
    const [d, setD] = useState<CustomerDraft>(() => customerFromText(initialText ?? ''));
    const [errors, setErrors] = useState<FieldErrors>({});
    const [processing, setProcessing] = useState(false);
    const set = <K extends keyof CustomerDraft>(k: K, v: CustomerDraft[K]) => setD((x) => ({ ...x, [k]: v }));
    const isCompany = d.kind === 'company';
    const close = useCallback(() => !processing && onClose(), [processing, onClose]);

    const text = (k: 'first_name' | 'last_name' | 'company_name' | 'contact_name' | 'vat_number' | 'tax_code' | 'email' | 'phone' | 'birth_place' | 'birth_date') => ({
        value: d[k],
        onChange: (e: { target: { value: string } }) => set(k, e.target.value),
        error: errors[k],
    });

    async function save() {
        setProcessing(true);
        const res = await postJson<CreatedOption>(url, d);
        setProcessing(false);
        if (res.ok) onCreated(res.data);
        else {
            setErrors(res.errors);
            showFirstError();
        }
    }

    return (
        <SidePanel title="Nuovo cliente" open onClose={close} onSubmit={save} submitLabel="Salva e inserisci" processing={processing}>
            <p className="rounded-md border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-950">
                Bastano <strong>nome, cognome e residenza</strong> (per un'azienda: ragione sociale, partita IVA e sede). Il resto puoi completarlo dopo dalla scheda del cliente, prima di generare il contratto.
            </p>
            <FormError message={errors._form} />
            <DuplicatesWarning raw={errors.duplicates} baseUrl={customersUrl} confirmed={d.confirm_duplicates} onConfirm={(v) => set('confirm_duplicates', v)} newTab />

            <Toggle
                label="Tipo di soggetto"
                value={d.kind}
                onChange={(v) => set('kind', v)}
                options={[
                    { v: 'private', l: 'Privato' },
                    { v: 'company', l: 'Azienda' },
                ]}
            />

            <Section title="Anagrafica">
                {isCompany ? (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Ragione sociale" required autoFocus className="sm:col-span-2" {...text('company_name')} />
                        <Field label="Partita IVA" required hint="11 cifre; per soggetti esteri con prefisso paese (es. DE…)." {...text('vat_number')} />
                        <Field label="Referente" hint="Facoltativo." {...text('contact_name')} />
                    </div>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Cognome" required autoFocus autoComplete="off" {...text('last_name')} />
                        <Field label="Nome" required autoComplete="off" {...text('first_name')} />
                    </div>
                )}
            </Section>

            <Section title="Contatti e dati per il contratto" hint="Facoltativi.">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Telefono" type="tel" {...text('phone')} />
                    <Field label="Email" type="email" {...text('email')} />
                    <Field label="Codice fiscale" {...text('tax_code')} />
                    {!isCompany && (
                        <>
                            <Field label="Luogo di nascita" hint="Es. «Torino (TO)»." {...text('birth_place')} />
                            <Field label="Data di nascita" type="date" {...text('birth_date')} />
                        </>
                    )}
                </div>
            </Section>

            <Section title={isCompany ? 'Sede' : 'Residenza'}>
                <AddressFields prefix="address" required value={d.address} onChange={(a) => set('address', a)} errors={errors} />
                {!isCompany && (
                    <div className="mt-4 space-y-4">
                        <Checkbox label="Il domicilio coincide con la residenza" checked={d.domicile_same_as_residence} onChange={(v) => set('domicile_same_as_residence', v)} />
                        {!d.domicile_same_as_residence && (
                            <div className="rounded-md border border-neutral-200 p-4">
                                <p className="mb-3 text-sm font-semibold">Domicilio</p>
                                <AddressFields prefix="domicile" required value={d.domicile} onChange={(a) => set('domicile', a)} errors={errors} />
                            </div>
                        )}
                    </div>
                )}
            </Section>

            <Section title="Note interne">
                <Textarea label="Note" hint="Visibili solo nel gestionale." rows={3} value={d.notes} onChange={(e) => set('notes', e.target.value)} error={errors.notes} />
            </Section>
        </SidePanel>
    );
}

/* ------------------------------------------------------------------ Veicolo */

type VehicleDraft = {
    type: string;
    make: string;
    model: string;
    version: string;
    plate: string;
    vin: string;
    mileage_km: string;
    registration_year: string;
    base_price: string;
    confirm_duplicates: boolean;
};

/** Dal testo cercato: una targa o un telaio vanno nel loro campo, altrimenti «Fiat Panda» → marca e modello. */
export function vehicleFromText(text: string, catalog: Catalog | null): VehicleDraft {
    const t = text.trim();
    const base: VehicleDraft = { type: 'car', make: '', model: '', version: '', plate: '', vin: '', mileage_km: '', registration_year: '', base_price: '', confirm_duplicates: false };
    const compact = t.replace(/[\s-]+/g, '').toUpperCase();
    if (/^[A-Z]{2}\d{3}[A-Z]{2}$/.test(compact)) return { ...base, plate: compact };
    if (/^[A-Z]{2}\d{5}$/.test(compact)) return { ...base, type: 'motorcycle', plate: compact };
    if (/^[A-HJ-NPR-Z0-9]{17}$/.test(compact) && /\d/.test(compact)) return { ...base, vin: compact };

    // Marca dal catalogo: la più lunga con cui inizia il testo («Alfa Romeo Giulia» → Alfa Romeo).
    const lower = t.toLowerCase();
    let found: { name: string; type: string } | null = null;
    for (const type of ['car', 'motorcycle'] as const) {
        for (const m of catalog?.[type] ?? []) {
            const n = m.name.toLowerCase();
            if ((lower === n || lower.startsWith(n + ' ')) && (!found || m.name.length > found.name.length)) found = { name: m.name, type };
        }
    }
    if (found) return { ...base, type: found.type, make: found.name, model: t.slice(found.name.length).trim() };
    const [make = '', ...rest] = t.split(/\s+/);
    return { ...base, make: cap(make), model: rest.join(' ') };
}

export function QuickVehiclePanel({
    initialText,
    url,
    catalog,
    onClose,
    onCreated,
}: {
    initialText: string | null;
    url: string;
    catalog: Catalog | null;
    onClose: () => void;
    onCreated: (o: CreatedOption) => void;
}) {
    const [d, setD] = useState<VehicleDraft>(() => vehicleFromText(initialText ?? '', catalog));
    const [errors, setErrors] = useState<FieldErrors>({});
    const [processing, setProcessing] = useState(false);
    const set = <K extends keyof VehicleDraft>(k: K, v: VehicleDraft[K]) => setD((x) => ({ ...x, [k]: v }));
    const close = useCallback(() => !processing && onClose(), [processing, onClose]);
    const makes = catalog?.[d.type === 'motorcycle' ? 'motorcycle' : 'car'] ?? [];
    const models = makes.find((m) => m.name.toLowerCase() === d.make.trim().toLowerCase())?.models ?? [];

    const text = (k: 'make' | 'model' | 'version' | 'plate' | 'vin' | 'mileage_km' | 'registration_year' | 'base_price') => ({
        value: d[k],
        onChange: (e: { target: { value: string } }) => set(k, e.target.value),
        error: errors[k],
    });

    async function save() {
        setProcessing(true);
        const res = await postJson<CreatedOption>(url, d);
        setProcessing(false);
        if (res.ok) onCreated(res.data);
        else {
            setErrors(res.errors);
            showFirstError();
        }
    }

    return (
        <SidePanel title="Nuovo veicolo" open onClose={close} onSubmit={save} submitLabel="Salva e inserisci" processing={processing}>
            <p className="rounded-md border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-950">
                Basta la <strong>marca</strong>: la scheda nasce in bozza e la completi dopo con foto, dati tecnici e costi. Per il contratto serviranno targa e stato d'uso.
            </p>
            <FormError message={errors._form} />
            <DuplicatesWarning
                raw={errors.duplicates}
                baseUrl={url}
                confirmed={d.confirm_duplicates}
                onConfirm={(v) => set('confirm_duplicates', v)}
                title="Targa già presente in un altro veicolo"
                confirmLabel="È un veicolo diverso: registra comunque"
                newTab
            />

            <Toggle
                label="Tipo di veicolo"
                value={d.type}
                onChange={(v) => set('type', v)}
                options={[
                    { v: 'car', l: 'Auto' },
                    { v: 'motorcycle', l: 'Moto' },
                ]}
            />

            <Section title="Veicolo">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Marca" required autoFocus list="quick-makes" autoComplete="off" {...text('make')} />
                    <Field label="Modello" list="quick-models" autoComplete="off" {...text('model')} />
                    <datalist id="quick-makes">
                        {makes.map((m) => (
                            <option key={m.name} value={m.name} />
                        ))}
                    </datalist>
                    <datalist id="quick-models">
                        {models.map((m) => (
                            <option key={m} value={m} />
                        ))}
                    </datalist>
                    <Field label="Versione" className="sm:col-span-2" hint="Es. 1.2 Lounge 69cv." {...text('version')} />
                </div>
            </Section>

            <Section title="Identificativi e dati" hint="Facoltativi.">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Targa" autoComplete="off" {...text('plate')} />
                    <Field label="Telaio" autoComplete="off" {...text('vin')} />
                    <Field label="Chilometri" inputMode="numeric" {...text('mileage_km')} />
                    <Field label="Anno di immatricolazione" inputMode="numeric" maxLength={4} {...text('registration_year')} />
                    <Field label="Prezzo di vendita (€)" inputMode="decimal" hint="Il prezzo richiesto, se lo conosci già." {...text('base_price')} />
                </div>
            </Section>
        </SidePanel>
    );
}
