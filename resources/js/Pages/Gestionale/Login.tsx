import { Head, usePage } from '@inertiajs/react';
import LoginForm from '../../Components/LoginForm';
import AuthLayout from '../../Layouts/AuthLayout';
import type { SharedProps } from '../../types';

export default function Login() {
    const { tenant, gestionalePath } = usePage<SharedProps>().props;
    return (
        <AuthLayout title="Accedi al gestionale" subtitle={tenant?.name}>
            <Head title="Accesso" />
            <LoginForm action={`${gestionalePath}/login`} remember />
            <p className="mt-4 text-xs text-neutral-500">Il recupero password in autonomia sarà disponibile con la gestione utenti (Fase 2).</p>
        </AuthLayout>
    );
}
