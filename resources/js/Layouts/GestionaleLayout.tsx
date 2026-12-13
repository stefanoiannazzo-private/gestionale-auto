import { router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import Flash from '../Components/Flash';
import type { SharedProps } from '../types';

export default function GestionaleLayout({ children, title }: { children: ReactNode; title: string }) {
    const { auth, tenant, gestionalePath } = usePage<SharedProps>().props;
    return (
        <div className="min-h-screen">
            <header className="border-b-4 border-brand-700 bg-white">
                <div className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3">
                    <a href={gestionalePath} className="font-bold text-ink">
                        {tenant?.name} <span className="font-normal text-neutral-500">· Gestionale</span>
                    </a>
                    <div className="flex items-center gap-3 text-sm">
                        <span className="hidden sm:inline">
                            {auth?.name} ({auth?.role_label})
                        </span>
                        <button
                            type="button"
                            onClick={() => router.post(`${gestionalePath}/logout`)}
                            className="rounded border border-neutral-300 px-3 py-1 hover:bg-neutral-100"
                        >
                            Esci
                        </button>
                    </div>
                </div>
            </header>
            <main className="mx-auto max-w-6xl space-y-6 px-4 py-8">
                <h1 className="text-2xl font-bold">{title}</h1>
                <Flash />
                {children}
            </main>
        </div>
    );
}
