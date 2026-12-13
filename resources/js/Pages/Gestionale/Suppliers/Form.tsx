import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AddressFields, { toAddress } from '../../../Components/AddressFields';
import DuplicatesWarning from '../../../Components/DuplicatesWarning';
import { Button, Card, Field, Textarea } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../../types';

type SupplierData = {
    id: number;
    company_name: string;
    street: string | null;
    postal_code: string | null;
    city: string | null;
    province: string | null;
    country: string | null;
    vat_number: string | null;
    email: string | null;
    phone: string | null;
    notes: string | null;
};

export default function Form({ supplier }: { supplier: SupplierData | null }) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/fornitori`;
    const initialAddress = toAddress(supplier);
    const form = useForm({
        company_name: supplier?.company_name ?? '',
        ...initialAddress,
        vat_number: supplier?.vat_number ?? '',
        email: supplier?.email ?? '',
        phone: supplier?.phone ?? '',
        notes: supplier?.notes ?? '',
        confirm_duplicates: false,
    });
    const errors = form.errors as Record<string, string | undefined>;

    function submit(e: FormEvent) {
        e.preventDefault();
        if (supplier) form.put(`${base}/${supplier.id}`, { preserveScroll: true });
        else form.post(base, { preserveScroll: true });
    }

    const title = supplier ? `Modifica ${supplier.company_name}` : 'Nuovo fornitore';
    const address = { street: form.data.street, postal_code: form.data.postal_code, city: form.data.city, province: form.data.province, country: form.data.country };
    const addressErrors = Object.fromEntries(['street', 'postal_code', 'city', 'province', 'country'].map((k) => [`a.${k}`, errors[k]]));

    return (
        <GestionaleLayout title={title}>
            <Head title={title} />
            <form onSubmit={submit} className="space-y-6" noValidate>
                <DuplicatesWarning raw={errors.duplicates} baseUrl={base} confirmed={form.data.confirm_duplicates} onConfirm={(v) => form.setData('confirm_duplicates', v)} />
                <Card title="Fornitore">
                    <Field label="Ragione sociale" required value={form.data.company_name} onChange={(e) => form.setData('company_name', e.target.value)} error={errors.company_name} />
                </Card>
                <Card title="Indirizzo">
                    <AddressFields prefix="a" value={address} onChange={(a) => form.setData((d) => ({ ...d, ...a }))} errors={addressErrors} />
                </Card>
                <Card title="Dati aggiuntivi">
                    <p className="mb-3 text-xs text-neutral-500">Campi facoltativi.</p>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="Partita IVA" value={form.data.vat_number} onChange={(e) => form.setData('vat_number', e.target.value)} error={errors.vat_number} />
                        <Field label="Telefono" type="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} error={errors.phone} />
                        <Field label="Email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={errors.email} />
                    </div>
                    <Textarea label="Note" className="mt-4" rows={4} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} error={errors.notes} />
                </Card>
                <div className="flex items-center gap-3">
                    <Button type="submit" disabled={form.processing}>
                        {supplier ? 'Salva modifiche' : 'Registra fornitore'}
                    </Button>
                    <Link href={supplier ? `${base}/${supplier.id}` : base} className="text-sm text-neutral-600 hover:underline">
                        Annulla
                    </Link>
                </div>
            </form>
        </GestionaleLayout>
    );
}
