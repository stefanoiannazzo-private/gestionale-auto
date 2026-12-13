import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Card, Checkbox, Field, Textarea } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';

type Settings = {
    display_name: string | null;
    legal_name: string | null;
    vat_number: string | null;
    email: string | null;
    phone: string | null;
    whatsapp: string | null;
    address_street: string | null;
    address_city: string | null;
    address_province: string | null;
    address_postal_code: string | null;
    opening_hours: string | null;
    about: string | null;
    show_negotiating_on_site: boolean;
};

export default function Edit({ settings }: { settings: Settings }) {
    const form = useForm({
        display_name: settings.display_name ?? '',
        legal_name: settings.legal_name ?? '',
        vat_number: settings.vat_number ?? '',
        email: settings.email ?? '',
        phone: settings.phone ?? '',
        whatsapp: settings.whatsapp ?? '',
        address_street: settings.address_street ?? '',
        address_city: settings.address_city ?? '',
        address_province: settings.address_province ?? '',
        address_postal_code: settings.address_postal_code ?? '',
        opening_hours: settings.opening_hours ?? '',
        about: settings.about ?? '',
        show_negotiating_on_site: settings.show_negotiating_on_site,
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        form.put(window.location.pathname, { preserveScroll: true });
    }

    const text = (key: Exclude<keyof typeof form.data, 'show_negotiating_on_site'>) => ({
        value: form.data[key],
        onChange: (e: { target: { value: string } }) => form.setData(key, e.target.value),
        error: form.errors[key],
    });

    return (
        <GestionaleLayout title="Impostazioni">
            <Head title="Impostazioni" />
            <form onSubmit={submit} className="space-y-6" noValidate>
                <p className="text-sm text-neutral-600">
                    Questi dati verranno usati dal sito pubblico (pagine Chi siamo e Contatti). Compila solo informazioni reali: i campi vuoti non vengono mostrati.
                </p>
                <Card title="Azienda">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Nome mostrato sul sito" {...text('display_name')} />
                        <Field label="Ragione sociale" {...text('legal_name')} />
                        <Field label="Partita IVA" {...text('vat_number')} />
                    </div>
                </Card>
                <Card title="Contatti">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="Email" type="email" {...text('email')} />
                        <Field label="Telefono" type="tel" {...text('phone')} />
                        <Field label="WhatsApp" type="tel" hint="Mostrato solo se compilato." {...text('whatsapp')} />
                    </div>
                </Card>
                <Card title="Sede">
                    <div className="grid gap-4 sm:grid-cols-6">
                        <Field label="Indirizzo" className="sm:col-span-6" {...text('address_street')} />
                        <Field label="Comune" className="sm:col-span-3" {...text('address_city')} />
                        <Field label="Provincia" className="sm:col-span-1" maxLength={4} {...text('address_province')} />
                        <Field label="CAP" className="sm:col-span-2" inputMode="numeric" {...text('address_postal_code')} />
                        <Textarea label="Orari" rows={4} className="sm:col-span-6" {...text('opening_hours')} />
                    </div>
                </Card>
                <Card title="Presentazione e sito">
                    <Textarea label="Chi siamo" rows={6} {...text('about')} />
                    <div className="mt-4">
                        <Checkbox
                            label="Mostra sul sito i veicoli «in trattativa» con il relativo badge"
                            hint="Se disattivato, i veicoli in trattativa non compaiono nel catalogo pubblico."
                            checked={form.data.show_negotiating_on_site}
                            onChange={(v) => form.setData('show_negotiating_on_site', v)}
                        />
                    </div>
                </Card>
                <Button type="submit" disabled={form.processing}>
                    Salva impostazioni
                </Button>
            </form>
        </GestionaleLayout>
    );
}
