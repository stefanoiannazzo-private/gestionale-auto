import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Field } from '../../Components/ui';
import AuthLayout from '../../Layouts/AuthLayout';
import type { SharedProps } from '../../types';

type Props = { token: string | null; email: string | null; name: string | null };

export default function AcceptInvitation({ token, email, name }: Props) {
    const { tenant, gestionalePath } = usePage<SharedProps>().props;
    const form = useForm({ password: '', password_confirmation: '' });

    if (!token) {
        return (
            <AuthLayout title="Link non valido" subtitle={tenant?.name}>
                <Head title="Link non valido" />
                <p className="text-sm text-neutral-700">
                    Il link di attivazione non è valido, è scaduto o è già stato usato. Chiedi un nuovo link a chi ti ha invitato.
                </p>
            </AuthLayout>
        );
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(`${gestionalePath}/invito/${token}`);
    }

    return (
        <AuthLayout title="Attiva il tuo account" subtitle={tenant?.name}>
            <Head title="Attivazione account" />
            <p className="mb-4 text-sm text-neutral-700">
                {name} ({email}): scegli la password per accedere al gestionale.
            </p>
            <form onSubmit={submit} className="space-y-4" noValidate>
                <Field
                    label="Nuova password"
                    type="password"
                    autoComplete="new-password"
                    required
                    hint="Almeno 12 caratteri, con lettere e numeri."
                    value={form.data.password}
                    onChange={(e) => form.setData('password', e.target.value)}
                    error={form.errors.password}
                />
                <Field
                    label="Conferma password"
                    type="password"
                    autoComplete="new-password"
                    required
                    value={form.data.password_confirmation}
                    onChange={(e) => form.setData('password_confirmation', e.target.value)}
                />
                <Button type="submit" disabled={form.processing} className="w-full">
                    Attiva account
                </Button>
            </form>
        </AuthLayout>
    );
}
