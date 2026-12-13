import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Card, Field, Select } from '../../../Components/ui';
import AdminLayout from '../../../Layouts/AdminLayout';

type Props = { baseDomain: string; domainTypes: Array<{ value: string; label: string }> };

export default function Create({ baseDomain, domainTypes }: Props) {
    const form = useForm({
        name: '',
        slug: '',
        domain_type: 'platform_subdomain',
        host: '',
        admin_name: '',
        admin_email: '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post('/admin/tenants');
    }

    function onSlug(value: string) {
        const slug = value.toLowerCase().replace(/[^a-z0-9-]/g, '-');
        form.setData((d) => ({
            ...d,
            slug,
            host: d.domain_type === 'platform_subdomain' ? (slug ? `${slug}.${baseDomain}` : '') : d.host,
        }));
    }

    return (
        <AdminLayout title="Nuovo tenant">
            <Head title="Nuovo tenant" />
            <form onSubmit={submit} className="space-y-6" noValidate>
                <Card title="Rivenditore">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Nome" required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                        <Field
                            label="Identificativo (slug)"
                            required
                            hint="Lettere minuscole, numeri e trattini. Non modificabile in seguito."
                            value={form.data.slug}
                            onChange={(e) => onSlug(e.target.value)}
                            error={form.errors.slug}
                        />
                    </div>
                </Card>
                <Card title="Dominio principale">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Select
                            label="Tipo"
                            options={domainTypes}
                            value={form.data.domain_type}
                            onChange={(e) => form.setData('domain_type', e.target.value)}
                            error={form.errors.domain_type}
                        />
                        <Field
                            label="Host"
                            required
                            hint={
                                form.data.domain_type === 'platform_subdomain'
                                    ? `Deve terminare con .${baseDomain}. Verificato automaticamente.`
                                    : 'Dominio del rivenditore (es. www.esempio.it). Resta da verificare finché DNS e HTTPS non sono configurati.'
                            }
                            value={form.data.host}
                            onChange={(e) => form.setData('host', e.target.value.toLowerCase())}
                            error={form.errors.host}
                        />
                    </div>
                </Card>
                <Card title="Primo amministratore">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Nome e cognome" required value={form.data.admin_name} onChange={(e) => form.setData('admin_name', e.target.value)} error={form.errors.admin_name} />
                        <Field label="Email" type="email" required value={form.data.admin_email} onChange={(e) => form.setData('admin_email', e.target.value)} error={form.errors.admin_email} />
                    </div>
                    <p className="mt-3 text-xs text-neutral-500">
                        Verrà generato un link di attivazione monouso, mostrato una sola volta. Il tenant nasce «Da attivare».
                    </p>
                </Card>
                <Button type="submit" disabled={form.processing}>
                    Crea tenant
                </Button>
            </form>
        </AdminLayout>
    );
}
