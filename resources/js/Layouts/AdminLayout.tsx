import { Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import Flash from '../Components/Flash';
import type { SharedProps } from '../types';

export default function AdminLayout({ children, title }: { children: ReactNode; title: string }) {
    const { auth } = usePage<SharedProps>().props;
    return (
        <div className="min-h-screen">
            <header className="bg-ink text-white">
                <div className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3">
                    <div className="flex items-center gap-6">
                        <Link href="/admin/tenants" className="font-bold">
                            Piattaforma <span className="text-brand-100">· Superadmin</span>
                        </Link>
                        <nav aria-label="Principale" className="hidden text-sm sm:block">
                            <Link href="/admin/tenants" className="hover:underline">
                                Tenant
                            </Link>
                        </nav>
                    </div>
                    <div className="flex items-center gap-3 text-sm">
                        <span className="hidden sm:inline">{auth?.email}</span>
                        <button type="button" onClick={() => router.post('/admin/logout')} className="rounded border border-white/30 px-3 py-1 hover:bg-white/10">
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
