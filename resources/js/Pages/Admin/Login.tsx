import { Head } from '@inertiajs/react';
import LoginForm from '../../Components/LoginForm';
import AuthLayout from '../../Layouts/AuthLayout';

export default function Login() {
    return (
        <AuthLayout title="Accesso superadmin" subtitle="Piattaforma">
            <Head title="Accesso superadmin" />
            <LoginForm action="/admin/login" />
        </AuthLayout>
    );
}
