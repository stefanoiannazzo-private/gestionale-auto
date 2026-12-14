import { Link, router, usePage } from '@inertiajs/react';
import { cx } from '../Components/ui';
import type { ReactNode } from 'react';
import Flash from '../Components/Flash';
import type { SharedProps } from '../types';

const NAV = [
    { href: '/admin/panoramica', label: 'Panoramica' },
    { href: '/admin/statistiche', label: 'Statistiche' },
    { href: '/admin/tenants', label: 'Rivenditori' },
    { href: '/admin/veicoli', label: 'Veicoli' },
    { href: '/admin/clienti', label: 'Clienti' },
    { href: '/admin/pratiche', label: 'Pratiche' },
    { href: '/admin/attivita', label: 'Registro attività' },
];

export default function AdminLayout({ children, title }: { children: ReactNode; title: string }) {
    const { auth } = usePage<SharedProps>().props;
    const url = usePage().url;
    return (
        <div className="min-h-screen">
            <header className="bg-ink text-white">
                <div className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3">
                    <div className="flex items-center gap-6">
                        <Link href="/admin/panoramica" className="font-bold">
                            Piattaforma <span className="text-brand-100">· Superadmin</span>
                        </Link>
                        <nav aria-label="Principale" className="hidden gap-1 text-sm md:flex">
                            {NAV.map((n) => (
                                <Link
                                    key={n.href}
                                    href={n.href}
                                    aria-current={url.startsWith(n.href) ? 'page' : undefined}
                                    className={cx('rounded px-2.5 py-1.5', url.startsWith(n.href) ? 'bg-white/15 font-semibold' : 'hover:bg-white/10')}
                                >
                                    {n.label}
                                </Link>
                            ))}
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
            <nav aria-label="Principale" className="flex gap-1 overflow-x-auto border-b border-neutral-200 bg-white px-3 py-2 text-sm md:hidden">
                {NAV.map((n) => (
                    <Link key={n.href} href={n.href} className={cx('shrink-0 rounded px-2.5 py-1.5', url.startsWith(n.href) ? 'bg-neutral-100 font-semibold' : '')}>
                        {n.label}
                    </Link>
                ))}
            </nav>
            <main className="mx-auto max-w-7xl space-y-6 px-4 py-8">
                <h1 className="text-2xl font-bold">{title}</h1>
                <Flash />
                {children}
            </main>
        </div>
    );
}
