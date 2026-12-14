import { Head, usePage } from '@inertiajs/react';
import { InstallBanner } from '../../Components/InstallBanner';
import LoginForm from '../../Components/LoginForm';
import AuthLayout from '../../Layouts/AuthLayout';
import type { SharedProps } from '../../types';

export default function Login() {
    const { tenant, gestionalePath } = usePage<SharedProps>().props;
    return (
        <AuthLayout title="Accedi al gestionale" subtitle={tenant?.name} after={<InstallBanner variant="login" />}>
            <Head title="Accesso" />
            <LoginForm action={`${gestionalePath}/login`} remember forgotHref={`${gestionalePath}/password-dimenticata`} />
        </AuthLayout>
    );
}
