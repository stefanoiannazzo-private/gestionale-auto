import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Field } from '../../Components/ui';
import AuthLayout from '../../Layouts/AuthLayout';
import type { SharedProps } from '../../types';

export default function ResetPassword({ token, email }: { token: string | null; email: string | null }) {
    const { tenant, gestionalePath } = usePage<SharedProps>().props;
    const form = useForm({ password: '', password_confirmation: '' });

    if (!token) {
        return (
            <AuthLayout title="Link non valido" subtitle={tenant?.name}>
                <Head title="Link non valido" />
                <p className="text-sm text-neutral-700">Il link è scaduto, è già stato usato o non è valido.</p>
                <p className="mt-4 text-sm">
                    <Link href={`${gestionalePath}/password-dimenticata`} className="text-brand-800 hover:underline">
                        Richiedi un nuovo link
                    </Link>
                </p>
            </AuthLayout>
        );
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(`${gestionalePath}/reimposta-password/${token}`);
    }

    return (
        <AuthLayout title="Nuova password" subtitle={tenant?.name}>
            <Head title="Nuova password" />
            <form onSubmit={submit} className="space-y-4" noValidate>
                <p className="text-sm text-neutral-700">Account: {email}</p>
                <Field
                    label="Nuova password"
                    type="password"
                    autoComplete="new-password"
                    hint="Almeno 12 caratteri, con lettere e numeri."
                    value={form.data.password}
                    onChange={(e) => form.setData('password', e.target.value)}
                    error={form.errors.password}
                />
                <Field label="Conferma password" type="password" autoComplete="new-password" value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} />
                <Button type="submit" disabled={form.processing} className="w-full">
                    Salva nuova password
                </Button>
            </form>
        </AuthLayout>
    );
}
