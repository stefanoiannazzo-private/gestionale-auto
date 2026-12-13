import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Card, Field } from '../../Components/ui';
import GestionaleLayout from '../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../types';

export default function Profile({ permissions }: { permissions: string[] }) {
    const { auth, gestionalePath } = usePage<SharedProps>().props;
    const form = useForm({ current_password: '', password: '', password_confirmation: '' });

    function submit(e: FormEvent) {
        e.preventDefault();
        form.put(`${gestionalePath}/profilo/password`, { preserveScroll: true, onSuccess: () => form.reset() });
    }

    return (
        <GestionaleLayout title="Il mio profilo">
            <Head title="Profilo" />
            <Card title="Account">
                <dl className="grid gap-2 text-sm sm:grid-cols-3">
                    <div>
                        <dt className="text-neutral-500">Nome</dt>
                        <dd>{auth?.name}</dd>
                    </div>
                    <div>
                        <dt className="text-neutral-500">Email</dt>
                        <dd>{auth?.email}</dd>
                    </div>
                    <div>
                        <dt className="text-neutral-500">Ruolo</dt>
                        <dd>{auth?.role_label}</dd>
                    </div>
                </dl>
                <p className="mt-4 text-sm font-medium">Cosa puoi fare</p>
                <ul className="mt-1 list-inside list-disc text-sm text-neutral-700">
                    {permissions.map((p) => (
                        <li key={p}>{p}</li>
                    ))}
                </ul>
            </Card>
            <Card title="Cambia password">
                <form onSubmit={submit} className="grid max-w-md gap-4" noValidate>
                    <Field label="Password attuale" type="password" autoComplete="current-password" value={form.data.current_password} onChange={(e) => form.setData('current_password', e.target.value)} error={form.errors.current_password} />
                    <Field
                        label="Nuova password"
                        type="password"
                        autoComplete="new-password"
                        hint="Almeno 12 caratteri, con lettere e numeri."
                        value={form.data.password}
                        onChange={(e) => form.setData('password', e.target.value)}
                        error={form.errors.password}
                    />
                    <Field label="Conferma nuova password" type="password" autoComplete="new-password" value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} />
                    <Button type="submit" disabled={form.processing}>
                        Cambia password
                    </Button>
                </form>
            </Card>
        </GestionaleLayout>
    );
}
