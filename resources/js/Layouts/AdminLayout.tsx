import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { BackButton } from '../Components/BackButton';
import Flash from '../Components/Flash';
import { NavIcon } from '../Components/navIcons';
import { cx } from '../Components/ui';
import type { SharedProps } from '../types';

type Item = { href: string; label: string; icon: string; also?: string[] };

const NAV: Array<{ title: string; items: Item[] }> = [
    {
        title: 'Piattaforma',
        items: [
            { href: '/admin/panoramica', label: 'Panoramica', icon: 'home' },
            { href: '/admin/tenants', label: 'Rivenditori', icon: 'store' },
            { href: '/admin/statistiche', label: 'Statistiche', icon: 'chart' },
        ],
    },
    {
        title: 'Dati di tutti i rivenditori',
        items: [
            { href: '/admin/veicoli', label: 'Veicoli', icon: 'car' },
            { href: '/admin/pratiche', label: 'Pratiche di vendita', icon: 'folder' },
            { href: '/admin/contratti', label: 'Contratti', icon: 'signature' },
            { href: '/admin/clienti', label: 'Clienti', icon: 'users' },
            { href: '/admin/fornitori', label: 'Fornitori', icon: 'truck' },
            { href: '/admin/lavorazioni', label: 'Lavorazioni', icon: 'wrench' },
            { href: '/admin/utenti', label: 'Utenti', icon: 'user' },
        ],
    },
    {
        title: 'Controllo',
        items: [{ href: '/admin/attivita', label: 'Registro attività', icon: 'list' }],
    },
];

function initials(name?: string | null): string {
    return (name ?? '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]!.toUpperCase())
        .join('');
}

function Sidebar({ onNavigate }: { onNavigate?: () => void }) {
    const { auth } = usePage<SharedProps>().props;
    const url = usePage().url.split('?')[0];
    return (
        <div className="flex h-full flex-col">
            <div className="flex items-center gap-3 border-b border-neutral-200 px-5 py-4">
                <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-700 text-white">
                    <NavIcon name="shield" className="h-6 w-6" />
                </span>
                <div className="min-w-0">
                    <p className="truncate font-bold leading-tight text-ink">Gestionale Auto</p>
                    <p className="text-[11px] font-semibold uppercase tracking-widest text-brand-700">Piattaforma</p>
                </div>
            </div>
            <nav aria-label="Menu della piattaforma" className="flex-1 space-y-5 overflow-y-auto px-3 py-4">
                {NAV.map((group) => (
                    <div key={group.title}>
                        <p className="px-3 text-[11px] font-semibold uppercase tracking-widest text-neutral-500">{group.title}</p>
                        <ul className="mt-1.5 space-y-0.5">
                            {group.items.map((item) => {
                                const active = url === item.href || url.startsWith(item.href + '/');
                                return (
                                    <li key={item.href}>
                                        <Link
                                            href={item.href}
                                            onClick={onNavigate}
                                            aria-current={active ? 'page' : undefined}
                                            className={cx(
                                                'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium',
                                                active ? 'bg-brand-50 text-brand-800' : 'text-neutral-700 hover:bg-neutral-100',
                                            )}
                                        >
                                            <NavIcon name={item.icon} className={cx('h-5 w-5', active ? 'text-brand-700' : 'text-neutral-500')} />
                                            {item.label}
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                ))}
            </nav>
            <div className="border-t border-neutral-200 p-3">
                <div className="flex items-center gap-3 px-2 py-2">
                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand-800">{initials(auth?.name)}</span>
                    <div className="min-w-0">
                        <p className="truncate text-sm font-semibold">{auth?.name}</p>
                        <p className="text-xs text-neutral-500">Superadmin</p>
                    </div>
                </div>
                <button
                    type="button"
                    onClick={() => router.post('/admin/logout')}
                    className="mt-1 flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-neutral-700 hover:bg-neutral-100"
                >
                    <NavIcon name="logout" className="h-5 w-5 text-neutral-500" />
                    Esci
                </button>
            </div>
        </div>
    );
}

export default function AdminLayout({ children, title, description, actions }: { children: ReactNode; title: string; description?: ReactNode; actions?: ReactNode }) {
    const { auth } = usePage<SharedProps>().props;
    const url = usePage().url;
    const [open, setOpen] = useState(false);
    useEffect(() => setOpen(false), [url]);

    return (
        <div className="min-h-screen bg-neutral-50 lg:grid lg:grid-cols-[17rem_1fr]">
            <a href="#contenuto" className="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2">
                Vai al contenuto
            </a>
            <aside className="hidden border-r border-neutral-200 bg-white lg:block">
                <div className="sticky top-0 h-screen">
                    <Sidebar />
                </div>
            </aside>

            {open && (
                <div className="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label="Menu della piattaforma">
                    <button type="button" aria-label="Chiudi menu" className="absolute inset-0 bg-black/40" onClick={() => setOpen(false)} />
                    <div className="absolute inset-y-0 left-0 w-72 max-w-[85vw] bg-white shadow-2xl">
                        <Sidebar onNavigate={() => setOpen(false)} />
                    </div>
                </div>
            )}

            <div className="min-w-0 overflow-x-clip">
                <header className="sticky top-0 z-30 border-b border-neutral-200 bg-white/95 backdrop-blur">
                    <div className="flex h-14 items-center gap-3 px-4">
                        <button
                            type="button"
                            onClick={() => setOpen(true)}
                            aria-label="Apri menu"
                            className="flex h-10 w-10 items-center justify-center rounded-lg text-neutral-700 hover:bg-neutral-100 lg:hidden"
                        >
                            <NavIcon name="menu" />
                        </button>
                        <span className="font-semibold text-neutral-800">Console piattaforma</span>
                        <span className="ml-auto flex h-9 w-9 items-center justify-center rounded-full bg-brand-700 text-xs font-bold text-white" title={auth?.email ?? undefined}>
                            {initials(auth?.name)}
                        </span>
                    </div>
                </header>
                <main id="contenuto" className="mx-auto max-w-7xl space-y-6 px-4 py-6 lg:px-8 lg:py-8">
                    <BackButton base="/admin" />
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0">
                            <h1 className="text-2xl font-bold">{title}</h1>
                            {description && <p className="mt-1 max-w-3xl text-sm text-neutral-600">{description}</p>}
                        </div>
                        {actions}
                    </div>
                    <Flash />
                    {children}
                </main>
            </div>
        </div>
    );
}
