import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Field } from '../../Components/ui';
import AuthLayout from '../../Layouts/AuthLayout';
import type { SharedProps } from '../../types';

export default function ForgotPassword() {
    const { tenant, gestionalePath } = usePage<SharedProps>().props;
    const form = useForm({ email: '' });

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(`${gestionalePath}/password-dimenticata`);
    }

    return (
        <AuthLayout title="Password dimenticata" subtitle={tenant?.name}>
            <Head title="Password dimenticata" />
            <form onSubmit={submit} className="space-y-4" noValidate>
                <p className="text-sm text-neutral-700">Inserisci l'email del tuo account: ti invieremo un link valido 2 ore per scegliere una nuova password.</p>
                <Field label="Email" type="email" autoComplete="username" required value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} />
                <Button type="submit" disabled={form.processing} className="w-full">
                    Invia link
                </Button>
            </form>
            <p className="mt-4 text-sm">
                <Link href={`${gestionalePath}/login`} className="text-brand-800 hover:underline">
                    Torna all'accesso
                </Link>
            </p>
        </AuthLayout>
    );
}
