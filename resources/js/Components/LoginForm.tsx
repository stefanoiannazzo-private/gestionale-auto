import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Field } from './ui';

export default function LoginForm({ action, remember = false, forgotHref }: { action: string; remember?: boolean; forgotHref?: string }) {
    const form = useForm({ email: '', password: '', remember: false });

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(action, { onFinish: () => form.reset('password') });
    }

    return (
        <form onSubmit={submit} className="space-y-4" noValidate>
            <Field
                label="Email"
                type="email"
                autoComplete="username"
                required
                value={form.data.email}
                onChange={(e) => form.setData('email', e.target.value)}
                error={form.errors.email}
            />
            <Field
                label="Password"
                type="password"
                autoComplete="current-password"
                required
                value={form.data.password}
                onChange={(e) => form.setData('password', e.target.value)}
                error={form.errors.password}
            />
            {forgotHref && (
                <p className="-mt-2 text-right text-sm">
                    <Link href={forgotHref} className="text-brand-800 hover:underline">
                        Password dimenticata?
                    </Link>
                </p>
            )}
            {remember && (
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={form.data.remember} onChange={(e) => form.setData('remember', e.target.checked)} />
                    Ricordami su questo dispositivo
                </label>
            )}
            <Button type="submit" disabled={form.processing} className="w-full">
                Accedi
            </Button>
        </form>
    );
}
