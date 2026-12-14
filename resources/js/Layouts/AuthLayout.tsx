import type { ReactNode } from 'react';
import Flash from '../Components/Flash';

export default function AuthLayout({ title, subtitle, children, after }: { title: string; subtitle?: string; children: ReactNode; after?: ReactNode }) {
    return (
        <main className="flex min-h-screen items-center justify-center px-4 py-12">
            <div className="w-full max-w-md space-y-6">
                <div>
                    <p className="text-sm font-semibold uppercase tracking-wide text-brand-700">{subtitle}</p>
                    <h1 className="mt-1 text-2xl font-bold">{title}</h1>
                </div>
                <Flash />
                <div className="rounded-lg border border-neutral-200 bg-white p-6 shadow-sm">{children}</div>
                {after}
            </div>
        </main>
    );
}
