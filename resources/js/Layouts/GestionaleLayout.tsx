import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { BackButton } from '../Components/BackButton';
import Flash from '../Components/Flash';
import { InstallBanner, openInstallBanner, useCanInstall } from '../Components/InstallBanner';
import { UpdateBanner } from '../Components/UpdateBanner';
import { NavIcon } from '../Components/navIcons';
import { cx } from '../Components/ui';
import type { SharedProps } from '../types';

type NavItem = {
    label: string;
    href?: string;
    also?: string[];
    permission?: string;
    phase?: number;
    icon?: string;
    /** Etichetta breve per la griglia del menu mobile. */
    short?: string;
};

const NAV: Array<{ title?: string; items: NavItem[] }> = [
    { items: [{ label: 'Bacheca', href: '', icon: 'home', short: 'Bacheca' }] },
    {
        title: 'Operatività',
        items: [
            {
                label: 'Veicoli',
                href: '/veicoli',
                icon: 'car',
                short: 'Veicoli',
                permission: 'vehicles.manage',
            },
            {
                label: 'Clienti',
                href: '/clienti',
                icon: 'users',
                short: 'Clienti',
                permission: 'customers.manage',
            },
            {
                label: 'Agenda',
                href: '/agenda',
                icon: 'calendar',
                short: 'Agenda',
                permission: 'customers.manage',
            },
            {
                label: 'Richieste dal sito',
                href: '/richieste',
                icon: 'inbox',
                short: 'Richieste',
                permission: 'customers.manage',
            },
            {
                label: 'Fornitori',
                href: '/fornitori',
                icon: 'truck',
                short: 'Fornitori',
                permission: 'suppliers.manage',
            },
            {
                label: 'Lavorazioni',
                href: '/lavorazioni',
                icon: 'wrench',
                short: 'Lavorazioni',
                permission: 'costs.manage',
            },
            {
                label: 'Pratiche di vendita',
                href: '/pratiche',
                icon: 'folder',
                short: 'Pratiche',
                permission: 'sales.manage',
            },
            {
                label: 'Contratti',
                href: '/contratti',
                icon: 'signature',
                short: 'Contratti',
                permission: 'sales.manage',
            },
            { label: 'Statistiche e bilancio', href: '/statistiche', also: ['/bilancio'], icon: 'chart', short: 'Statistiche', permission: 'economics.view' },
            {
                label: 'Importa documento',
                href: '/importazioni',
                icon: 'upload',
                short: 'Importa',
                permission: 'imports.manage',
            },
            {
                label: 'Pubblicazioni',
                href: '/pubblicazioni',
                icon: 'globe',
                short: 'Pubblicazioni',
                permission: 'publications.manage',
            },
        ],
    },
    {
        title: 'Amministrazione',
        items: [
            { label: 'Utenti', href: '/utenti', icon: 'key', short: 'Utenti', permission: 'users.manage' },
            {
                label: 'Registro attività',
                href: '/attivita',
                icon: 'list',
                short: 'Registro',
                permission: 'audit.view',
            },
            {
                label: 'Impostazioni',
                href: '/impostazioni',
                icon: 'gear',
                short: 'Impostazioni',
                permission: 'settings.manage',
            },
        ],
    },
];

function initials(name?: string): string {
    return (name ?? '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]!.toUpperCase())
        .join('');
}

function isActive(item: NavItem, url: string, base: string): boolean {
    if (item.href === undefined) return false;
    if (item.href === '') return url === base;
    return url.startsWith(`${base}${item.href}`) || (item.also ?? []).some((a) => url.startsWith(`${base}${a}`));
}

function Nav({ onNavigate }: { onNavigate?: () => void }) {
    const { auth, gestionalePath } = usePage<SharedProps>().props;
    const url = usePage().url.split('?')[0];
    const can = auth?.can ?? [];

    return (
        <nav aria-label="Menu del gestionale" className="space-y-6">
            {NAV.map((group, i) => {
                const items = group.items.filter((item) => !item.permission || can.includes(item.permission));
                if (items.length === 0) return null;
                return (
                    <div key={i}>
                        {group.title && <p className="px-3 text-xs font-semibold uppercase tracking-wide text-neutral-500">{group.title}</p>}
                        <ul className="mt-1 space-y-0.5">
                            {items.map((item) => {
                                if (item.href === undefined) {
                                    return (
                                        <li key={item.label}>
                                            <span
                                                aria-disabled="true"
                                                className="flex items-center justify-between rounded-md px-3 py-2 text-sm text-neutral-400"
                                                title={`Disponibile con la Fase ${item.phase}`}
                                            >
                                                {item.label}
                                                <span className="text-[10px] uppercase">Fase {item.phase}</span>
                                            </span>
                                        </li>
                                    );
                                }
                                const href = `${gestionalePath}${item.href}`;
                                const active = isActive(item, url, gestionalePath);
                                return (
                                    <li key={item.label}>
                                        <Link
                                            href={href}
                                            onClick={onNavigate}
                                            aria-current={active ? 'page' : undefined}
                                            className={cx('block rounded-md px-3 py-2 text-sm font-medium', active ? 'bg-brand-50 text-brand-800' : 'text-neutral-700 hover:bg-neutral-100')}
                                        >
                                            {item.label}
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                );
            })}
        </nav>
    );
}

/** Scorciatoie della barra in basso (le prime tre consentite all'utente). */
const SHORTCUTS = ['/veicoli', '/pratiche', '/statistiche', '/clienti', ''];

const QUICK: Array<{ label: string; href: string; icon: string; permission: string }> = [
    { label: 'Nuovo veicolo', href: '/veicoli/nuovo', icon: 'car', permission: 'vehicles.manage' },
    { label: 'Nuovo cliente', href: '/clienti/nuovo', icon: 'users', permission: 'customers.manage' },
    { label: 'Nuova pratica', href: '/pratiche/nuova', icon: 'folder', permission: 'sales.manage' },
    { label: 'Nuovo fornitore', href: '/fornitori/nuovo', icon: 'truck', permission: 'suppliers.manage' },
    { label: 'Importa documento', href: '/importazioni', icon: 'upload', permission: 'imports.manage' },
];

function Tile({ href, icon, label, active, onClick }: { href?: string; icon: string; label: string; active?: boolean; onClick?: () => void }) {
    const body = (
        <>
            <span
                className={cx(
                    'flex h-14 w-14 items-center justify-center rounded-2xl transition',
                    active ? 'bg-brand-700 text-white shadow-md shadow-brand-700/30' : 'bg-neutral-100 text-neutral-700',
                )}
            >
                <NavIcon name={icon} />
            </span>
            <span className={cx('text-center text-xs leading-tight', active ? 'font-semibold text-brand-800' : 'text-neutral-700')}>{label}</span>
        </>
    );
    const cls = 'flex flex-col items-center gap-1.5 rounded-xl py-1 focus-visible:outline-offset-2';
    return href !== undefined ? (
        <Link href={href} onClick={onClick} aria-current={active ? 'page' : undefined} className={cls}>
            {body}
        </Link>
    ) : (
        <button type="button" onClick={onClick} className={cls}>
            {body}
        </button>
    );
}

/** Menu per telefono e tablet: barra flottante in basso, pulsante + centrale e pannello con tutte le sezioni. */
function MobileNav() {
    const { auth, gestionalePath } = usePage<SharedProps>().props;
    const url = usePage().url.split('?')[0];
    const can = auth?.can ?? [];
    const [sheet, setSheet] = useState<null | 'menu' | 'new'>(null);

    const items = NAV.flatMap((g) => g.items).filter((i) => i.href !== undefined && (!i.permission || can.includes(i.permission)));
    const shortcuts = SHORTCUTS.map((h) => items.find((i) => i.href === h))
        .filter((i): i is NavItem => !!i)
        .slice(0, 3);
    const quick = QUICK.filter((q) => can.includes(q.permission));
    const close = () => setSheet(null);
    const canInstall = useCanInstall();

    useEffect(() => {
        if (!sheet) return;
        const onKey = (e: KeyboardEvent) => e.key === 'Escape' && setSheet(null);
        window.addEventListener('keydown', onKey);
        const overflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            window.removeEventListener('keydown', onKey);
            document.body.style.overflow = overflow;
        };
    }, [sheet]);

    useEffect(() => router.on('navigate', () => setSheet(null)), []);

    const shortcut = (item: NavItem | undefined) =>
        item ? (
            <Link
                href={`${gestionalePath}${item.href}`}
                aria-current={isActive(item, url, gestionalePath) ? 'page' : undefined}
                className={cx(
                    'flex flex-col items-center justify-center gap-0.5 rounded-full py-1 text-[10px] font-medium',
                    isActive(item, url, gestionalePath) && !sheet ? 'text-brand-700' : 'text-neutral-500',
                )}
            >
                <NavIcon name={item.icon ?? 'list'} />
                {item.short ?? item.label}
            </Link>
        ) : (
            <span />
        );

    return (
        <div className="lg:hidden">
            {sheet && (
                <div className="fixed inset-0 z-40" role="dialog" aria-modal="true" aria-label={sheet === 'menu' ? 'Tutte le sezioni' : 'Crea nuovo'}>
                    <button type="button" aria-label="Chiudi" className="absolute inset-0 bg-black/40" onClick={close} />
                    <div className="absolute inset-x-0 bottom-0 max-h-[88vh] overflow-y-auto rounded-t-3xl bg-white px-5 pb-36 pt-3 shadow-2xl">
                        <div className="mx-auto mb-4 h-1.5 w-10 rounded-full bg-neutral-300" aria-hidden="true" />
                        {sheet === 'menu' ? (
                            <>
                                <p className="mb-3 text-xs font-semibold uppercase tracking-widest text-neutral-500">Tutte le sezioni</p>
                                <div className="grid grid-cols-4 gap-x-2 gap-y-4">
                                    {items.map((item) => (
                                        <Tile
                                            key={item.label}
                                            href={`${gestionalePath}${item.href}`}
                                            icon={item.icon ?? 'list'}
                                            label={item.short ?? item.label}
                                            active={isActive(item, url, gestionalePath)}
                                            onClick={close}
                                        />
                                    ))}
                                </div>
                                <p className="mb-3 mt-6 text-xs font-semibold uppercase tracking-widest text-neutral-500">Account</p>
                                <div className="grid grid-cols-4 gap-x-2 gap-y-4">
                                    <Tile href={`${gestionalePath}/profilo`} icon="user" label="Profilo" active={url.startsWith(`${gestionalePath}/profilo`)} onClick={close} />
                                    {canInstall && (
                                        <Tile
                                            icon="install"
                                            label="Installa l'app"
                                            onClick={() => {
                                                close();
                                                openInstallBanner();
                                            }}
                                        />
                                    )}
                                    <Tile icon="logout" label="Esci" onClick={() => router.post(`${gestionalePath}/logout`)} />
                                </div>
                            </>
                        ) : (
                            <>
                                <p className="mb-3 text-xs font-semibold uppercase tracking-widest text-neutral-500">Crea nuovo</p>
                                <div className="grid grid-cols-4 gap-x-2 gap-y-4">
                                    {quick.map((q) => (
                                        <Tile key={q.href} href={`${gestionalePath}${q.href}`} icon={q.icon} label={q.label} onClick={close} />
                                    ))}
                                </div>
                            </>
                        )}
                    </div>
                </div>
            )}

            <nav
                aria-label="Menu rapido"
                className="fixed inset-x-3 z-50 mx-auto grid h-16 max-w-md grid-cols-5 items-center rounded-full border border-neutral-200 bg-white/95 px-2 shadow-xl shadow-neutral-900/10 backdrop-blur"
                style={{ bottom: 'max(0.75rem, env(safe-area-inset-bottom))' }}
            >
                {shortcut(shortcuts[0])}
                {shortcut(shortcuts[1])}
                <div className="flex justify-center">
                    {quick.length > 0 && (
                        <button
                            type="button"
                            onClick={() => setSheet(sheet === 'new' ? null : 'new')}
                            aria-label={sheet === 'new' ? 'Chiudi' : 'Crea nuovo'}
                            aria-expanded={sheet === 'new'}
                            className="-mt-8 flex h-16 w-16 items-center justify-center rounded-full bg-brand-700 text-white shadow-lg shadow-brand-700/40 ring-4 ring-neutral-50 transition active:scale-95"
                        >
                            <NavIcon name={sheet === 'new' ? 'close' : 'plus'} className="h-7 w-7" />
                        </button>
                    )}
                </div>
                {shortcut(shortcuts[2])}
                <div className="flex justify-center">
                    <button
                        type="button"
                        onClick={() => setSheet(sheet === 'menu' ? null : 'menu')}
                        aria-label={sheet === 'menu' ? 'Chiudi menu' : 'Apri menu'}
                        aria-expanded={sheet === 'menu'}
                        className="flex h-11 w-14 items-center justify-center rounded-full bg-brand-50 text-brand-700"
                    >
                        <NavIcon name={sheet === 'menu' ? 'close' : 'menu'} />
                    </button>
                </div>
            </nav>
        </div>
    );
}

function SidebarInstall() {
    const canInstall = useCanInstall();
    if (!canInstall) return null;
    return (
        <div className="border-t border-neutral-200 p-3">
            <button type="button" onClick={openInstallBanner} className="flex w-full items-center gap-2 rounded-lg bg-brand-50 px-3 py-2.5 text-sm font-semibold text-brand-800 hover:bg-brand-100">
                <NavIcon name="install" className="h-5 w-5" />
                Installa l'app
            </button>
        </div>
    );
}

export default function GestionaleLayout({ children, title, actions }: { children: ReactNode; title: string; actions?: ReactNode }) {
    const { auth, tenant, gestionalePath, support } = usePage<SharedProps>().props;
    return (
        <>
            {support && (
                <div role="status" className="sticky top-0 z-[55] flex h-12 items-center justify-between gap-3 bg-amber-400 px-4 text-sm text-amber-950 shadow-md">
                    <p className="min-w-0 truncate">
                        <strong className="font-bold uppercase tracking-wide">Modalità assistente</strong>
                        <span className="hidden sm:inline">
                            {' '}
                            · Sei nel gestionale di {tenant?.name} come {support.admin_name}. Ogni azione viene registrata.
                        </span>
                    </p>
                    <button
                        type="button"
                        onClick={() => router.post(`${gestionalePath}/assistenza/esci`)}
                        className="shrink-0 rounded-md bg-amber-950 px-3 py-1.5 font-semibold text-white hover:bg-black"
                    >
                        Esci dall'assistenza
                    </button>
                </div>
            )}
            <div className={cx('min-h-screen lg:grid lg:grid-cols-[16rem_1fr]', support && 'ring-4 ring-inset ring-amber-400')}>
                <a href="#contenuto" className="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2">
                    Vai al contenuto
                </a>

                <aside className="hidden border-r border-neutral-200 bg-white lg:block">
                    <div className={cx('sticky flex flex-col overflow-y-auto', support ? 'top-12 h-[calc(100vh-3rem)]' : 'top-0 h-screen')}>
                        <div className="border-b-4 border-brand-700 px-4 py-4">
                            <Link href={gestionalePath} className="block font-bold leading-tight text-ink">
                                {tenant?.name}
                            </Link>
                            <p className="text-xs text-neutral-500">Gestionale</p>
                        </div>
                        <div className="flex-1 px-2 py-4">
                            <Nav />
                        </div>
                        <SidebarInstall />
                    </div>
                </aside>

                <div className="min-w-0 overflow-x-clip">
                    <UpdateBanner url={`${gestionalePath}/versione`} offsetTop={!!support} />
                    <header className={cx('sticky z-30 border-b border-neutral-200 bg-white/95 backdrop-blur', support ? 'top-12' : 'top-0')}>
                        <div className="flex items-center justify-between gap-4 px-4 py-3">
                            <span className="truncate font-semibold lg:hidden">{tenant?.name}</span>
                            <div className="ml-auto flex items-center gap-3 text-sm">
                                <Link href={`${gestionalePath}/profilo`} className="hidden hover:underline sm:inline">
                                    {auth?.name} <span className="text-neutral-500">({auth?.role_label})</span>
                                </Link>
                                <Link
                                    href={`${gestionalePath}/profilo`}
                                    aria-label="Profilo"
                                    className="flex h-9 w-9 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand-800 sm:hidden"
                                >
                                    {initials(auth?.name)}
                                </Link>
                                <button
                                    type="button"
                                    onClick={() => router.post(`${gestionalePath}/logout`)}
                                    className="hidden rounded border border-neutral-300 px-3 py-1 hover:bg-neutral-100 lg:inline-block"
                                >
                                    Esci
                                </button>
                            </div>
                        </div>
                    </header>
                    <main id="contenuto" className="mx-auto max-w-5xl space-y-6 px-4 pb-36 pt-6 lg:py-8">
                        <BackButton base={gestionalePath} />
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h1 className="text-2xl font-bold">{title}</h1>
                            {actions}
                        </div>
                        <Flash />
                        {children}
                    </main>
                </div>
                <MobileNav />
            </div>
            <InstallBanner />
        </>
    );
}
