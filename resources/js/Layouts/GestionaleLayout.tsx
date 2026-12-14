import { Link, router, usePage } from "@inertiajs/react";
import { useEffect, useState, type ReactNode } from "react";
import Flash from "../Components/Flash";
import { UpdateBanner } from "../Components/UpdateBanner";
import { cx } from "../Components/ui";
import type { SharedProps } from "../types";

type NavItem = {
    label: string;
    href?: string;
    permission?: string;
    phase?: number;
};

const NAV: Array<{ title?: string; items: NavItem[] }> = [
    { items: [{ label: "Bacheca", href: "" }] },
    {
        title: "Operatività",
        items: [
            {
                label: "Veicoli",
                href: "/veicoli",
                permission: "vehicles.manage",
            },
            {
                label: "Clienti",
                href: "/clienti",
                permission: "customers.manage",
            },
            {
                label: "Richieste dal sito",
                href: "/richieste",
                permission: "customers.manage",
            },
            {
                label: "Fornitori",
                href: "/fornitori",
                permission: "suppliers.manage",
            },
            {
                label: "Lavorazioni",
                href: "/lavorazioni",
                permission: "costs.manage",
            },
            {
                label: "Pratiche di vendita",
                href: "/pratiche",
                permission: "sales.manage",
            },
            {
                label: "Contratti",
                href: "/contratti",
                permission: "sales.manage",
            },
            {
                label: "Importa documento",
                href: "/importazioni",
                permission: "imports.manage",
            },
            {
                label: "Pubblicazioni",
                href: "/pubblicazioni",
                permission: "publications.manage",
            },
        ],
    },
    {
        title: "Amministrazione",
        items: [
            { label: "Utenti", href: "/utenti", permission: "users.manage" },
            {
                label: "Registro attività",
                href: "/attivita",
                permission: "audit.view",
            },
            {
                label: "Impostazioni",
                href: "/impostazioni",
                permission: "settings.manage",
            },
        ],
    },
];

function Nav({ onNavigate }: { onNavigate?: () => void }) {
    const { auth, gestionalePath } = usePage<SharedProps>().props;
    const url = usePage().url.split("?")[0];
    const can = auth?.can ?? [];

    return (
        <nav aria-label="Menu del gestionale" className="space-y-6">
            {NAV.map((group, i) => {
                const items = group.items.filter(
                    (item) => !item.permission || can.includes(item.permission),
                );
                if (items.length === 0) return null;
                return (
                    <div key={i}>
                        {group.title && (
                            <p className="px-3 text-xs font-semibold uppercase tracking-wide text-neutral-500">
                                {group.title}
                            </p>
                        )}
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
                                                <span className="text-[10px] uppercase">
                                                    Fase {item.phase}
                                                </span>
                                            </span>
                                        </li>
                                    );
                                }
                                const href = `${gestionalePath}${item.href}`;
                                const active =
                                    item.href === ""
                                        ? url === gestionalePath
                                        : url.startsWith(href);
                                return (
                                    <li key={item.label}>
                                        <Link
                                            href={href}
                                            onClick={onNavigate}
                                            aria-current={
                                                active ? "page" : undefined
                                            }
                                            className={cx(
                                                "block rounded-md px-3 py-2 text-sm font-medium",
                                                active
                                                    ? "bg-brand-50 text-brand-800"
                                                    : "text-neutral-700 hover:bg-neutral-100",
                                            )}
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

export default function GestionaleLayout({
    children,
    title,
    actions,
}: {
    children: ReactNode;
    title: string;
    actions?: ReactNode;
}) {
    const { auth, tenant, gestionalePath } = usePage<SharedProps>().props;
    const [open, setOpen] = useState(false);

    useEffect(() => {
        if (!open) return;
        const onKey = (e: KeyboardEvent) =>
            e.key === "Escape" && setOpen(false);
        window.addEventListener("keydown", onKey);
        return () => window.removeEventListener("keydown", onKey);
    }, [open]);

    return (
        <div className="min-h-screen lg:grid lg:grid-cols-[16rem_1fr]">
            <a
                href="#contenuto"
                className="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2"
            >
                Vai al contenuto
            </a>

            <aside className="hidden border-r border-neutral-200 bg-white lg:block">
                <div className="sticky top-0 flex h-screen flex-col overflow-y-auto">
                    <div className="border-b-4 border-brand-700 px-4 py-4">
                        <Link
                            href={gestionalePath}
                            className="block font-bold leading-tight text-ink"
                        >
                            {tenant?.name}
                        </Link>
                        <p className="text-xs text-neutral-500">Gestionale</p>
                    </div>
                    <div className="flex-1 px-2 py-4">
                        <Nav />
                    </div>
                </div>
            </aside>

            {open && (
                <div
                    className="fixed inset-0 z-40 lg:hidden"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Menu"
                >
                    <button
                        type="button"
                        aria-label="Chiudi menu"
                        className="absolute inset-0 bg-black/40"
                        onClick={() => setOpen(false)}
                    />
                    <div className="absolute inset-y-0 left-0 w-72 overflow-y-auto bg-white px-2 py-4 shadow-xl">
                        <div className="mb-4 flex items-center justify-between px-2">
                            <span className="font-bold">{tenant?.name}</span>
                            <button
                                type="button"
                                onClick={() => setOpen(false)}
                                className="rounded px-2 py-1 text-sm hover:bg-neutral-100"
                                autoFocus
                            >
                                Chiudi
                            </button>
                        </div>
                        <Nav onNavigate={() => setOpen(false)} />
                    </div>
                </div>
            )}

            <div className="min-w-0">
                <UpdateBanner url={`${gestionalePath}/versione`} />
                <header className="sticky top-0 z-30 border-b border-neutral-200 bg-white/95 backdrop-blur">
                    <div className="flex items-center justify-between gap-4 px-4 py-3">
                        <button
                            type="button"
                            onClick={() => setOpen(true)}
                            className="rounded-md border border-neutral-300 px-3 py-1.5 text-sm lg:hidden"
                            aria-expanded={open}
                        >
                            Menu
                        </button>
                        <span className="font-semibold lg:hidden">
                            {tenant?.name}
                        </span>
                        <div className="ml-auto flex items-center gap-3 text-sm">
                            <Link
                                href={`${gestionalePath}/profilo`}
                                className="hidden hover:underline sm:inline"
                            >
                                {auth?.name}{" "}
                                <span className="text-neutral-500">
                                    ({auth?.role_label})
                                </span>
                            </Link>
                            <button
                                type="button"
                                onClick={() =>
                                    router.post(`${gestionalePath}/logout`)
                                }
                                className="rounded border border-neutral-300 px-3 py-1 hover:bg-neutral-100"
                            >
                                Esci
                            </button>
                        </div>
                    </div>
                </header>
                <main
                    id="contenuto"
                    className="mx-auto max-w-5xl space-y-6 px-4 py-8"
                >
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h1 className="text-2xl font-bold">{title}</h1>
                        {actions}
                    </div>
                    <Flash />
                    {children}
                </main>
            </div>
        </div>
    );
}
