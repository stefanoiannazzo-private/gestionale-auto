import { Head, Link, router, useForm, usePage } from "@inertiajs/react";
import {
    useEffect,
    useRef,
    useState,
    type DragEvent,
    type FormEvent,
    type ReactNode,
} from "react";
import { ChannelCard, type ChannelRow } from "../../../Components/channels";
import { SaleHistory, type SaleHistoryRow } from "../../../Components/sales";
import {
    CostCell,
    ReleaseDate,
    WorkLink,
    WorkStatus,
    type CostAmounts,
    type WorkRow,
} from "../../../Components/costs";
import {
    Button,
    Card,
    EmptyState,
    Field,
    StatusBadge,
    cx,
    formatDate,
    formatDateTime,
    formatNumber,
} from "../../../Components/ui";
import GestionaleLayout from "../../../Layouts/GestionaleLayout";
import type { SharedProps } from "../../../types";

type Photo = {
    id: number;
    is_cover: boolean;
    thumb: string;
    medium: string;
    large: string;
    width: number;
    height: number;
    original_name: string | null;
};
type Doc = {
    id: number;
    managed: boolean;
    category_label: string;
    description: string | null;
    original_name: string;
    size: number;
    uploaded_by: string | null;
    created_at: string;
    url: string;
};
type Missing = {
    required: Array<{ key: string; label: string }>;
    recommended: Array<{ key: string; label: string }>;
};
type Cycle = {
    id: number;
    current: boolean;
    commercial_label: string;
    purchase_date: string | null;
    created_at: string;
};
type Vehicle = {
    id: number;
    title: string;
    type: string;
    type_label: string;
    make: string | null;
    model: string | null;
    version: string | null;
    plate: string | null;
    vin: string | null;
    color: string | null;
    fuel_label: string | null;
    gearbox_label: string | null;
    body_label: string | null;
    displacement_cc: number | null;
    registration_year: number | null;
    registration_month: number | null;
    power_kw: number | null;
    power_cv: number | null;
    doors: number | null;
    seats: number | null;
    emission_class: string | null;
    features: string[];
    mileage_km: number | null;
    public_description: string | null;
    base_price: string | null;
    purchase_price: string | null;
    purchase_date: string | null;
    internal_notes: string | null;
    commercial_status: string;
    commercial_label: string;
    editorial_status: string;
    editorial_label: string;
    is_open: boolean;
    sold: {
        sale_id: number;
        date: string | null;
        price: string | null;
        customer: string;
    } | null;
};
type Limits = {
    photo_max_mb: number;
    photo_max_count: number;
    photo_formats: string;
    photo_min_side: number;
    document_max_mb: number;
    document_formats: string;
};
type CostRow = CostAmounts & {
    id: number;
    category: string;
    category_label: string;
    description: string | null;
    incurred_on: string | null;
    supplier: { id: number; name: string } | null;
    work_order_id: number | null;
    excluded: boolean;
};
type Summary = {
    purchase: string | null;
    actual_net: string;
    actual_vat: string;
    actual_total: string;
    estimates_total: string;
    estimates_count: number;
    gross_cost: string;
    base_price: string | null;
    final_price: string | null;
    gross_difference: string | null;
};
type Props = {
    vehicle: Vehicle;
    canCosts: boolean;
    canSales: boolean;
    conditionReport: {
        saved_at: string | null;
        edit_url: string;
        pdf_url: string | null;
    };
    sales: SaleHistoryRow[];
    channels: ChannelRow[];
    canPublish: boolean;
    works: WorkRow[];
    costs: CostRow[];
    summary: Summary | null;
    missing: Missing;
    photos: Photo[];
    documents: Doc[] | null;
    cycles: Cycle[];
    canEconomics: boolean;
    canNewCycle: boolean;
    limits: Limits;
    commercialOptions: Array<{ value: string; label: string }>;
};

type Tab =
    | "riepilogo"
    | "acquisto"
    | "dati"
    | "foto"
    | "documenti"
    | "costi"
    | "vendita"
    | "canali";

function Info({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-xs text-neutral-500">{label}</dt>
            <dd className="mt-0.5 text-sm">
                {children === null || children === undefined || children === ""
                    ? "—"
                    : children}
            </dd>
        </div>
    );
}

function NotYet({ phase, children }: { phase: number; children: ReactNode }) {
    return (
        <div className="rounded-md border border-dashed border-neutral-300 bg-neutral-50 px-4 py-6 text-sm text-neutral-700">
            <p className="mb-1 text-xs font-semibold uppercase tracking-wide text-neutral-500">
                Disponibile con la Fase {phase}
            </p>
            {children}
        </div>
    );
}

const formatSize = (b: number) =>
    b >= 1048576
        ? `${(b / 1048576).toLocaleString("it-IT", { maximumFractionDigits: 1 })} MB`
        : `${Math.max(1, Math.round(b / 1024))} KB`;

function xsrf(): string {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : "";
}

export default function Show(props: Props) {
    const {
        vehicle: v,
        missing,
        photos,
        documents,
        cycles,
        canEconomics,
        canNewCycle,
        limits,
        commercialOptions,
    } = props;
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/veicoli/${v.id}`;
    const initialTab =
        (typeof window !== "undefined" &&
            (window.location.hash.slice(1) as Tab)) ||
        "riepilogo";
    const [tab, setTab] = useState<Tab>(initialTab);
    const archived = v.editorial_status === "archived";

    const tabs: Array<{
        id: Tab;
        label: string;
        phase?: number;
        hidden?: boolean;
        count?: number;
    }> = [
        { id: "riepilogo", label: "Riepilogo" },
        { id: "acquisto", label: "Acquisto", hidden: !canEconomics },
        { id: "dati", label: "Dati tecnici" },
        { id: "foto", label: "Foto", count: photos.length },
        {
            id: "documenti",
            label: "Documenti",
            hidden: !canEconomics,
            count: documents?.length,
        },
        {
            id: "costi",
            label: "Costi e lavori",
            count:
                props.works.length +
                props.costs.filter((c) => !c.work_order_id).length,
        },
        {
            id: "vendita",
            label: "Vendita e pratiche",
            count: props.sales.length,
        },
        {
            id: "canali",
            label: "Canali",
            count: props.channels.filter((c) => c.publication?.wants_published)
                .length,
        },
    ];

    function select(t: Tab) {
        setTab(t);
        window.history.replaceState(window.history.state, "", `#${t}`);
    }

    const post = (path: string, data: Record<string, string> = {}) =>
        router.post(`${base}/${path}`, data, { preserveScroll: true });

    return (
        <GestionaleLayout
            title={v.title}
            actions={
                <div className="flex flex-wrap gap-2">
                    <Link
                        href={`${base}/modifica`}
                        className="rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800"
                    >
                        Modifica
                    </Link>
                    {archived ? (
                        <Button
                            variant="secondary"
                            onClick={() => post("ripristina")}
                        >
                            Ripristina
                        </Button>
                    ) : (
                        <Button
                            variant="secondary"
                            onClick={() => post("archivia")}
                        >
                            Archivia
                        </Button>
                    )}
                </div>
            }
        >
            <Head title={v.title} />

            <div className="mb-4 flex flex-wrap items-center gap-2 text-sm">
                <StatusBadge
                    status={v.commercial_status}
                    label={v.commercial_label}
                />
                <StatusBadge
                    status={v.editorial_status}
                    label={`Scheda: ${v.editorial_label.toLowerCase()}`}
                />
                <span className="text-neutral-600">
                    {v.type_label}
                    {v.plate ? ` · ${v.plate}` : ""}
                </span>
            </div>

            <div
                role="tablist"
                aria-label="Sezioni della scheda"
                className="mb-5 flex gap-1 overflow-x-auto border-b border-neutral-200"
            >
                {tabs
                    .filter((t) => !t.hidden)
                    .map((t) => (
                        <button
                            key={t.id}
                            role="tab"
                            type="button"
                            aria-selected={tab === t.id}
                            onClick={() => select(t.id)}
                            className={cx(
                                "-mb-px shrink-0 border-b-2 px-3 py-2 text-sm whitespace-nowrap",
                                tab === t.id
                                    ? "border-brand-700 font-semibold text-brand-800"
                                    : "border-transparent text-neutral-600 hover:text-neutral-900",
                                t.phase !== undefined &&
                                    tab !== t.id &&
                                    "text-neutral-400",
                            )}
                        >
                            {t.label}
                            {t.count !== undefined && t.count > 0 && (
                                <span className="ml-1 text-xs text-neutral-500">
                                    ({t.count})
                                </span>
                            )}
                            {t.phase && (
                                <span className="ml-1 text-[10px] uppercase">
                                    F{t.phase}
                                </span>
                            )}
                        </button>
                    ))}
            </div>

            <div role="tabpanel">
                {tab === "riepilogo" && (
                    <Summary
                        {...props}
                        onTab={select}
                        post={post}
                        gestionalePath={gestionalePath}
                    />
                )}
                {tab === "acquisto" && canEconomics && (
                    <Card title="Acquisto">
                        <dl className="grid gap-4 sm:grid-cols-3">
                            <Info label="Data di acquisto">
                                {v.purchase_date
                                    ? formatDate(v.purchase_date)
                                    : null}
                            </Info>
                            <Info label="Prezzo di acquisto">
                                {v.purchase_price
                                    ? `${v.purchase_price} (nessuna IVA aggiunta)`
                                    : null}
                            </Info>
                            <Info label="Chilometri all'ingresso">
                                {v.mileage_km !== null
                                    ? `${formatNumber(v.mileage_km)} km`
                                    : null}
                            </Info>
                        </dl>
                        <p className="mt-4 text-sm text-neutral-600">
                            Documento di acquisto: lo trovi nella sezione{" "}
                            <button
                                type="button"
                                className="font-medium text-brand-800 underline"
                                onClick={() => select("documenti")}
                            >
                                Documenti
                            </button>
                            . L'importazione automatica dal documento arriva con
                            la Fase 7.
                        </p>
                        {cycles.length > 1 && (
                            <div className="mt-5">
                                <p className="mb-2 text-sm font-semibold">
                                    Ingressi in stock di questo veicolo
                                </p>
                                <ul className="space-y-1 text-sm">
                                    {cycles.map((c) => (
                                        <li key={c.id}>
                                            {c.current ? (
                                                <span className="font-medium">
                                                    Questo ingresso
                                                </span>
                                            ) : (
                                                <Link
                                                    href={`${gestionalePath}/veicoli/${c.id}`}
                                                    className="text-brand-800 underline"
                                                >
                                                    Ingresso del{" "}
                                                    {formatDate(c.created_at)}
                                                </Link>
                                            )}{" "}
                                            · {c.commercial_label}
                                            {c.purchase_date &&
                                                ` · acquistato il ${formatDate(c.purchase_date)}`}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                        {canNewCycle && (
                            <div className="mt-5">
                                <Button
                                    variant="secondary"
                                    onClick={() => post("nuovo-ingresso")}
                                >
                                    Registra un nuovo ingresso in stock
                                    (riacquisto)
                                </Button>
                            </div>
                        )}
                    </Card>
                )}
                {tab === "dati" && <Technical v={v} />}
                {tab === "foto" && (
                    <Gallery base={base} photos={photos} limits={limits} />
                )}
                {tab === "documenti" && documents && (
                    <div className="space-y-6">
                        <ConditionReportCard data={props.conditionReport} />
                        <Documents
                            base={base}
                            documents={documents}
                            limits={limits}
                        />
                    </div>
                )}
                {tab === "costi" && (
                    <CostsTab
                        base={base}
                        gestionalePath={gestionalePath}
                        {...props}
                    />
                )}
                {tab === "vendita" && (
                    <div className="mb-6">
                        <ConditionReportCard data={props.conditionReport} />
                    </div>
                )}
                {tab === "vendita" && (
                    <Card
                        title="Vendita e pratiche"
                        actions={
                            props.canSales && v.is_open ? (
                                <Link
                                    href={`${gestionalePath}/pratiche/nuova?veicolo=${v.id}`}
                                    className="rounded-md bg-brand-700 px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-800"
                                >
                                    Nuova pratica
                                </Link>
                            ) : undefined
                        }
                    >
                        {!props.canSales ? (
                            <p className="text-sm text-neutral-600">
                                Non hai il permesso per le pratiche di vendita.
                            </p>
                        ) : (
                            <SaleHistory
                                sales={props.sales}
                                base={gestionalePath}
                                show="customer"
                                empty="Nessuna pratica per questo ingresso in stock. Il veicolo risulta venduto solo quando una pratica viene confermata."
                            />
                        )}
                    </Card>
                )}
                {tab === "canali" && (
                    <Card title="Canali di pubblicazione">
                        <p className="mb-4 text-sm text-neutral-600">
                            Si pubblica una scheda «pronta». Il prezzo eredita
                            il prezzo base finché non ne imposti uno specifico
                            per il canale. Alla vendita il veicolo viene
                            ritirato da tutti i canali.
                        </p>
                        <div className="space-y-3">
                            {props.channels.map((c) => (
                                <ChannelCard
                                    key={c.key}
                                    c={c}
                                    base={base}
                                    basePrice={v.base_price}
                                    canPublish={props.canPublish}
                                    isOpen={v.is_open}
                                    ready={v.editorial_status === "ready"}
                                />
                            ))}
                        </div>
                    </Card>
                )}
            </div>
        </GestionaleLayout>
    );
}

function Summary({
    vehicle: v,
    missing,
    photos,
    commercialOptions,
    onTab,
    post,
    gestionalePath,
}: Props & {
    onTab: (t: Tab) => void;
    post: (path: string, data?: Record<string, string>) => void;
    gestionalePath: string;
}) {
    const cover = photos.find((p) => p.is_cover);
    const archived = v.editorial_status === "archived";
    return (
        <div className="grid gap-6 lg:grid-cols-3">
            <div className="space-y-6 lg:col-span-2">
                <Card>
                    <div className="grid gap-5 sm:grid-cols-5">
                        <div className="sm:col-span-2">
                            {cover ? (
                                <button
                                    type="button"
                                    onClick={() => onTab("foto")}
                                    className="block w-full overflow-hidden rounded-md bg-neutral-100"
                                >
                                    <img
                                        src={cover.medium}
                                        alt="Copertina"
                                        className="aspect-[4/3] w-full object-cover"
                                    />
                                </button>
                            ) : (
                                <button
                                    type="button"
                                    onClick={() => onTab("foto")}
                                    className="flex aspect-[4/3] w-full items-center justify-center rounded-md border border-dashed border-neutral-300 text-sm text-neutral-600"
                                >
                                    Aggiungi le foto
                                </button>
                            )}
                        </div>
                        <dl className="grid grid-cols-2 gap-4 sm:col-span-3">
                            <Info label="Prezzo di pubblicazione">
                                {v.base_price}
                            </Info>
                            <Info label="Chilometri">
                                {v.mileage_km !== null
                                    ? `${formatNumber(v.mileage_km)} km`
                                    : null}
                            </Info>
                            <Info label="Immatricolazione">
                                {v.registration_year
                                    ? `${v.registration_month ? String(v.registration_month).padStart(2, "0") + "/" : ""}${v.registration_year}`
                                    : null}
                            </Info>
                            <Info label="Alimentazione">{v.fuel_label}</Info>
                            <Info label="Cambio">{v.gearbox_label}</Info>
                            <Info label="Potenza">
                                {v.power_kw
                                    ? `${v.power_kw} kW (${v.power_cv} CV)`
                                    : null}
                            </Info>
                        </dl>
                    </div>
                </Card>
                <Card title="Descrizione pubblica">
                    {v.public_description ? (
                        <p className="text-sm whitespace-pre-line">
                            {v.public_description}
                        </p>
                    ) : (
                        <p className="text-sm text-neutral-500">
                            Non ancora scritta.
                        </p>
                    )}
                    {v.features.length > 0 && (
                        <ul className="mt-4 flex flex-wrap gap-2">
                            {v.features.map((f) => (
                                <li
                                    key={f}
                                    className="rounded-full bg-neutral-100 px-2.5 py-1 text-xs"
                                >
                                    {f}
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
                {v.internal_notes && (
                    <Card title="Note interne">
                        <p className="text-sm whitespace-pre-line">
                            {v.internal_notes}
                        </p>
                    </Card>
                )}
            </div>

            <div className="space-y-6">
                <Card title="Stato commerciale">
                    {v.is_open ? (
                        <div className="flex flex-wrap gap-2">
                            {commercialOptions.map((o) => (
                                <button
                                    key={o.value}
                                    type="button"
                                    aria-pressed={
                                        v.commercial_status === o.value
                                    }
                                    onClick={() =>
                                        v.commercial_status !== o.value &&
                                        post("stato", { status: o.value })
                                    }
                                    className={cx(
                                        "rounded-md border px-3 py-1.5 text-sm",
                                        v.commercial_status === o.value
                                            ? "border-brand-700 bg-brand-50 font-semibold text-brand-800"
                                            : "border-neutral-300 hover:bg-neutral-50",
                                    )}
                                >
                                    {o.label}
                                </button>
                            ))}
                        </div>
                    ) : (
                        <div className="text-sm">
                            <p className="font-medium">Venduta</p>
                            {v.sold && (
                                <p className="mt-1 text-neutral-700">
                                    {v.sold.date &&
                                        `Il ${formatDate(v.sold.date)} a ${v.sold.customer}`}
                                    {v.sold.price && ` per ${v.sold.price}`}.{" "}
                                    <Link
                                        href={`${gestionalePath}/pratiche/${v.sold.sale_id}`}
                                        className="text-brand-800 underline"
                                    >
                                        Apri la pratica
                                    </Link>
                                </p>
                            )}
                        </div>
                    )}
                    <p className="mt-3 text-xs text-neutral-500">
                        «Venduta» si ottiene solo confermando la pratica di
                        vendita.
                    </p>
                </Card>

                <Card title="Pronta per la pubblicazione?">
                    {missing.required.length === 0 ? (
                        <p className="text-sm text-green-800">
                            Tutti i dati obbligatori ci sono.
                        </p>
                    ) : (
                        <>
                            <p className="text-sm font-medium text-amber-900">
                                Mancano dati obbligatori:
                            </p>
                            <ul className="mt-2 list-inside list-disc text-sm text-amber-900">
                                {missing.required.map((m) => (
                                    <li key={m.key}>{m.label}</li>
                                ))}
                            </ul>
                        </>
                    )}
                    {missing.recommended.length > 0 && (
                        <details className="mt-3 text-sm">
                            <summary className="cursor-pointer text-neutral-700">
                                Consigliati per annunci più completi (
                                {missing.recommended.length})
                            </summary>
                            <ul className="mt-2 list-inside list-disc text-neutral-600">
                                {missing.recommended.map((m) => (
                                    <li key={m.key}>{m.label}</li>
                                ))}
                            </ul>
                        </details>
                    )}
                    <div className="mt-4">
                        {archived ? (
                            <p className="text-sm text-neutral-600">
                                Scheda archiviata.
                            </p>
                        ) : v.editorial_status === "ready" ? (
                            <Button
                                variant="secondary"
                                onClick={() => post("bozza")}
                            >
                                Riporta in bozza
                            </Button>
                        ) : (
                            <Button
                                onClick={() => post("pronta")}
                                disabled={missing.required.length > 0}
                            >
                                Segna come pronta
                            </Button>
                        )}
                    </div>
                    <p className="mt-3 text-xs text-neutral-500">
                        «Pronta» non pubblica nulla da sola: scegli i canali
                        nella sezione Canali.
                    </p>
                </Card>
            </div>
        </div>
    );
}

function CostsTab({
    base,
    gestionalePath,
    canCosts,
    works,
    costs,
    summary,
}: Props & { base: string; gestionalePath: string }) {
    const others = costs.filter((c) => !c.work_order_id);
    return (
        <div className="grid gap-6 lg:grid-cols-3">
            <div className="space-y-6 lg:col-span-2">
                {!canCosts ? (
                    <Card title="Lavorazioni e spese">
                        <p className="text-sm text-neutral-600">
                            Non hai il permesso per gestire lavorazioni e costi.
                        </p>
                    </Card>
                ) : (
                    <>
                        <Card
                            title="Lavorazioni"
                            actions={
                                <Link
                                    href={`${base}/lavorazioni/nuova`}
                                    className="rounded-md bg-brand-700 px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-800"
                                >
                                    Nuova lavorazione
                                </Link>
                            }
                        >
                            {works.length === 0 ? (
                                <EmptyState>
                                    Nessuna lavorazione. Un veicolo può averne
                                    più di una, anche con fornitori diversi.
                                </EmptyState>
                            ) : (
                                <ul className="divide-y divide-neutral-100">
                                    {works.map((w) => (
                                        <li
                                            key={w.id}
                                            className={
                                                w.overdue
                                                    ? "-mx-2 rounded-md bg-red-50 px-2"
                                                    : ""
                                            }
                                        >
                                            <div className="flex flex-wrap items-start justify-between gap-3 py-3">
                                                <div className="min-w-0">
                                                    <p className="text-sm">
                                                        <WorkLink
                                                            w={w}
                                                            base={
                                                                gestionalePath
                                                            }
                                                        >
                                                            {w.description}
                                                        </WorkLink>
                                                    </p>
                                                    {w.supplier && (
                                                        <p className="text-xs text-neutral-600">
                                                            <Link
                                                                href={`${gestionalePath}/fornitori/${w.supplier.id}`}
                                                                className="hover:underline"
                                                            >
                                                                {
                                                                    w.supplier
                                                                        .name
                                                                }
                                                            </Link>
                                                            {w.assigned_on &&
                                                                ` · affidata il ${formatDate(w.assigned_on)}`}
                                                        </p>
                                                    )}
                                                    <p className="mt-1 text-xs">
                                                        <ReleaseDate w={w} />
                                                    </p>
                                                </div>
                                                <div
                                                    className={cx(
                                                        "flex flex-col items-start gap-1 text-sm sm:items-end",
                                                        w.status ===
                                                            "cancelled" &&
                                                            "opacity-60",
                                                    )}
                                                >
                                                    <WorkStatus w={w} />
                                                    <CostCell cost={w.cost} />
                                                </div>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>

                        <Card
                            title="Altre spese"
                            actions={
                                <div className="flex gap-2">
                                    <Link
                                        href={`${base}/spese/nuova?categoria=transfer`}
                                        className="rounded-md border border-neutral-300 px-3 py-1.5 text-sm hover:bg-neutral-50"
                                    >
                                        + Voltura
                                    </Link>
                                    <Link
                                        href={`${base}/spese/nuova?categoria=transport`}
                                        className="rounded-md border border-neutral-300 px-3 py-1.5 text-sm hover:bg-neutral-50"
                                    >
                                        + Trasporto
                                    </Link>
                                    <Link
                                        href={`${base}/spese/nuova?categoria=other`}
                                        className="rounded-md border border-neutral-300 px-3 py-1.5 text-sm hover:bg-neutral-50"
                                    >
                                        + Altro
                                    </Link>
                                </div>
                            }
                        >
                            {others.length === 0 ? (
                                <EmptyState>
                                    Nessuna spesa di voltura, trasporto o altro.
                                </EmptyState>
                            ) : (
                                <ul className="divide-y divide-neutral-100">
                                    {others.map((c) => (
                                        <li
                                            key={c.id}
                                            className="flex flex-wrap items-start justify-between gap-3 py-3"
                                        >
                                            <div className="min-w-0 text-sm">
                                                <Link
                                                    href={`${base}/spese/${c.id}/modifica`}
                                                    className="font-medium text-brand-800 hover:underline"
                                                >
                                                    {c.category_label}
                                                    {c.description
                                                        ? `: ${c.description}`
                                                        : ""}
                                                </Link>
                                                <p className="text-xs text-neutral-600">
                                                    {[
                                                        c.supplier?.name,
                                                        c.incurred_on
                                                            ? formatDate(
                                                                  c.incurred_on,
                                                              )
                                                            : null,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(" · ") || "—"}
                                                </p>
                                            </div>
                                            <div className="flex flex-col items-start gap-1 text-sm sm:items-end">
                                                <CostCell cost={c} />
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    </>
                )}
            </div>

            <div>
                {summary ? (
                    <Card title="Riepilogo economico">
                        <dl className="space-y-2 text-sm">
                            <Row
                                label="Prezzo di acquisto"
                                value={summary.purchase ?? "Non indicato"}
                            />
                            <Row
                                label="Costi consuntivi (IVA inclusa dove presente)"
                                value={summary.actual_total}
                            />
                            <p className="pl-3 text-xs text-neutral-500">
                                di cui imponibile {summary.actual_net} e IVA{" "}
                                {summary.actual_vat}
                            </p>
                            <div className="border-t border-neutral-200 pt-2">
                                <Row
                                    label="Costo complessivo lordo gestionale"
                                    value={summary.gross_cost}
                                    strong
                                />
                            </div>
                            {summary.estimates_count > 0 && (
                                <div className="rounded-md bg-amber-50 px-3 py-2 text-amber-950">
                                    <Row
                                        label={
                                            summary.estimates_count === 1
                                                ? "Stima ancora aperta (esclusa)"
                                                : `${summary.estimates_count} stime ancora aperte (escluse)`
                                        }
                                        value={summary.estimates_total}
                                    />
                                </div>
                            )}
                            <div className="border-t border-neutral-200 pt-2">
                                <Row
                                    label="Prezzo di pubblicazione"
                                    value={summary.base_price ?? "—"}
                                />
                                <Row
                                    label="Prezzo definitivo"
                                    value={
                                        summary.final_price ?? "nessuna vendita"
                                    }
                                />
                                <Row
                                    label="Differenza gestionale lorda"
                                    value={summary.gross_difference ?? "—"}
                                    strong
                                />
                            </div>
                        </dl>
                        <p className="mt-4 text-xs text-neutral-600">
                            La differenza gestionale lorda è prezzo definitivo −
                            prezzo di acquisto − costi consuntivi. Non è un
                            utile netto, né un calcolo fiscale del margine o una
                            liquidazione IVA. Le stime e le lavorazioni
                            annullate non entrano nei totali.
                        </p>
                    </Card>
                ) : (
                    <Card title="Riepilogo economico">
                        <p className="text-sm text-neutral-600">
                            Visibile solo a chi ha il permesso sui dati
                            economici.
                        </p>
                    </Card>
                )}
            </div>
        </div>
    );
}

function Row({
    label,
    value,
    strong,
}: {
    label: string;
    value: string;
    strong?: boolean;
}) {
    return (
        <div className="flex items-baseline justify-between gap-3">
            <dt className="text-neutral-700">{label}</dt>
            <dd
                className={cx(
                    "text-right whitespace-nowrap",
                    strong && "font-semibold",
                )}
            >
                {value}
            </dd>
        </div>
    );
}

function Technical({ v }: { v: Vehicle }) {
    const isCar = v.type === "car";
    return (
        <div className="space-y-6">
            <Card title="Identificazione">
                <dl className="grid gap-4 sm:grid-cols-3">
                    <Info label="Tipo">{v.type_label}</Info>
                    <Info label="Marca">{v.make}</Info>
                    <Info label="Modello">{v.model}</Info>
                    <Info label="Versione / allestimento">{v.version}</Info>
                    <Info label="Targa">{v.plate}</Info>
                    <Info label="Telaio (VIN)">
                        {v.vin ? (
                            <span className="font-mono text-xs">{v.vin}</span>
                        ) : null}
                    </Info>
                </dl>
            </Card>
            <Card title="Caratteristiche">
                <dl className="grid gap-4 sm:grid-cols-4">
                    <Info label="Immatricolazione">
                        {v.registration_year
                            ? `${v.registration_month ? String(v.registration_month).padStart(2, "0") + "/" : ""}${v.registration_year}`
                            : null}
                    </Info>
                    <Info label="Chilometri">
                        {v.mileage_km !== null
                            ? `${formatNumber(v.mileage_km)} km`
                            : null}
                    </Info>
                    <Info label="Alimentazione">{v.fuel_label}</Info>
                    <Info label="Cambio">{v.gearbox_label}</Info>
                    <Info label="Cilindrata">
                        {v.displacement_cc
                            ? `${formatNumber(v.displacement_cc)} cm³`
                            : null}
                    </Info>
                    <Info label="Potenza">
                        {v.power_kw
                            ? `${v.power_kw} kW (${v.power_cv} CV)`
                            : null}
                    </Info>
                    <Info label="Colore">{v.color}</Info>
                    <Info label={isCar ? "Carrozzeria" : "Categoria"}>
                        {v.body_label}
                    </Info>
                    {isCar && <Info label="Porte">{v.doors}</Info>}
                    {isCar && <Info label="Posti">{v.seats}</Info>}
                    <Info label="Classe emissioni">{v.emission_class}</Info>
                </dl>
            </Card>
        </div>
    );
}

type UploadState = { total: number; done: number; errors: string[] };

function Gallery({
    base,
    photos,
    limits,
}: {
    base: string;
    photos: Photo[];
    limits: Limits;
}) {
    const [order, setOrder] = useState<Photo[]>(photos);
    const [dirty, setDirty] = useState(false);
    const [dragId, setDragId] = useState<number | null>(null);
    const [upload, setUpload] = useState<UploadState | null>(null);
    const [confirmDelete, setConfirmDelete] = useState<number | null>(null);
    const input = useRef<HTMLInputElement>(null);

    useEffect(() => {
        setOrder(photos);
        setDirty(false);
    }, [photos]);

    function move(from: number, to: number) {
        if (to < 0 || to >= order.length || from === to) return;
        const next = [...order];
        const [item] = next.splice(from, 1);
        next.splice(to, 0, item);
        setOrder(next);
        setDirty(true);
    }

    function onDrop(e: DragEvent, targetId: number) {
        e.preventDefault();
        if (dragId === null) return;
        move(
            order.findIndex((p) => p.id === dragId),
            order.findIndex((p) => p.id === targetId),
        );
        setDragId(null);
    }

    async function uploadFiles(files: FileList | null) {
        if (!files || files.length === 0) return;
        const list = Array.from(files);
        const state: UploadState = { total: list.length, done: 0, errors: [] };
        setUpload({ ...state });
        for (const file of list) {
            const body = new FormData();
            body.append("photo", file);
            try {
                const res = await fetch(`${base}/foto`, {
                    method: "POST",
                    body,
                    credentials: "same-origin",
                    headers: {
                        Accept: "application/json",
                        "X-Requested-With": "XMLHttpRequest",
                        "X-XSRF-TOKEN": xsrf(),
                    },
                });
                if (!res.ok) {
                    const json = await res.json().catch(() => null);
                    const msg =
                        json?.errors?.photo?.[0] ??
                        json?.message ??
                        `errore ${res.status}`;
                    state.errors.push(`${file.name}: ${msg}`);
                }
            } catch {
                state.errors.push(`${file.name}: connessione interrotta`);
            }
            state.done += 1;
            setUpload({ ...state });
        }
        if (input.current) input.current.value = "";
        router.reload({ only: ["photos", "missing", "flash"] });
    }

    return (
        <Card title="Foto per gli annunci">
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <input
                    ref={input}
                    id="photo-input"
                    type="file"
                    multiple
                    accept="image/jpeg,image/png,image/webp"
                    className="sr-only"
                    onChange={(e) => uploadFiles(e.target.files)}
                />
                <label
                    htmlFor="photo-input"
                    className="cursor-pointer rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800"
                >
                    Carica foto
                </label>
                <p className="text-xs text-neutral-600">
                    {limits.photo_formats} · massimo{" "}
                    {limits.photo_max_mb.toLocaleString("it-IT")} MB ciascuna ·
                    lato corto almeno {limits.photo_min_side} px · fino a{" "}
                    {limits.photo_max_count} foto. I dati di posizione (EXIF)
                    vengono rimossi dalle versioni per gli annunci.
                </p>
            </div>

            {upload && (
                <div
                    className="mb-4 rounded-md border border-neutral-200 bg-neutral-50 px-4 py-3 text-sm"
                    aria-live="polite"
                >
                    {upload.done < upload.total
                        ? `Caricamento ${upload.done + 1} di ${upload.total}…`
                        : `Caricate ${upload.total - upload.errors.length} di ${upload.total}.`}
                    {upload.errors.length > 0 && (
                        <ul className="mt-2 list-inside list-disc text-red-800">
                            {upload.errors.map((e) => (
                                <li key={e}>{e}</li>
                            ))}
                        </ul>
                    )}
                </div>
            )}

            {order.length === 0 ? (
                <EmptyState>
                    Nessuna foto. La prima caricata diventa la copertina.
                </EmptyState>
            ) : (
                <>
                    <p className="mb-3 text-xs text-neutral-600">
                        Trascina le foto o usa le frecce per cambiare l'ordine,
                        poi salva. L'ordine sarà lo stesso sui canali che lo
                        supportano.
                    </p>
                    <ol className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        {order.map((p, i) => (
                            <li
                                key={p.id}
                                draggable
                                onDragStart={() => setDragId(p.id)}
                                onDragOver={(e) => e.preventDefault()}
                                onDrop={(e) => onDrop(e, p.id)}
                                className={cx(
                                    "overflow-hidden rounded-md border bg-white",
                                    p.is_cover
                                        ? "border-brand-700 ring-1 ring-brand-700"
                                        : "border-neutral-200",
                                    dragId === p.id && "opacity-50",
                                )}
                            >
                                <div className="relative">
                                    <img
                                        src={p.thumb}
                                        alt={`Foto ${i + 1}`}
                                        className="aspect-[4/3] w-full cursor-move object-cover"
                                        loading="lazy"
                                    />
                                    <span className="absolute top-1.5 left-1.5 rounded bg-black/60 px-1.5 py-0.5 text-xs text-white">
                                        {i + 1}
                                    </span>
                                    {p.is_cover && (
                                        <span className="absolute top-1.5 right-1.5 rounded bg-brand-700 px-1.5 py-0.5 text-xs font-semibold text-white">
                                            Copertina
                                        </span>
                                    )}
                                </div>
                                <div className="flex items-center justify-between gap-1 px-2 py-1.5 text-xs">
                                    <div className="flex gap-1">
                                        <button
                                            type="button"
                                            aria-label="Sposta prima"
                                            disabled={i === 0}
                                            onClick={() => move(i, i - 1)}
                                            className="rounded border border-neutral-300 px-1.5 disabled:opacity-40"
                                        >
                                            ←
                                        </button>
                                        <button
                                            type="button"
                                            aria-label="Sposta dopo"
                                            disabled={i === order.length - 1}
                                            onClick={() => move(i, i + 1)}
                                            className="rounded border border-neutral-300 px-1.5 disabled:opacity-40"
                                        >
                                            →
                                        </button>
                                    </div>
                                    {confirmDelete === p.id ? (
                                        <span className="flex gap-1">
                                            <button
                                                type="button"
                                                className="font-semibold text-red-700"
                                                onClick={() =>
                                                    router.delete(
                                                        `${base}/foto/${p.id}`,
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                Elimina
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setConfirmDelete(null)
                                                }
                                            >
                                                No
                                            </button>
                                        </span>
                                    ) : (
                                        <span className="flex gap-2">
                                            {!p.is_cover && (
                                                <button
                                                    type="button"
                                                    className="text-brand-800 hover:underline"
                                                    onClick={() =>
                                                        router.post(
                                                            `${base}/foto/${p.id}/copertina`,
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    Copertina
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                className="text-neutral-600 hover:text-red-700"
                                                onClick={() =>
                                                    setConfirmDelete(p.id)
                                                }
                                            >
                                                Elimina
                                            </button>
                                        </span>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ol>
                    {dirty && (
                        <div className="mt-4 flex gap-3">
                            <Button
                                onClick={() =>
                                    router.put(
                                        `${base}/foto/ordine`,
                                        { order: order.map((p) => p.id) },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Salva ordine
                            </Button>
                            <Button
                                variant="secondary"
                                onClick={() => {
                                    setOrder(photos);
                                    setDirty(false);
                                }}
                            >
                                Annulla
                            </Button>
                        </div>
                    )}
                </>
            )}
        </Card>
    );
}

function ConditionReportCard({ data }: { data: Props["conditionReport"] }) {
    return (
        <Card
            title="Stato d'uso"
            actions={
                <Link
                    href={data.edit_url}
                    className="rounded-md bg-brand-700 px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-800"
                >
                    {data.saved_at ? "Modifica" : "Compila"}
                </Link>
            }
        >
            {data.saved_at ? (
                <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                    <span>
                        Compilato, ultimo salvataggio{" "}
                        {formatDateTime(data.saved_at)}.
                    </span>
                    {data.pdf_url && (
                        <>
                            <a
                                href={data.pdf_url}
                                target="_blank"
                                rel="noopener"
                                className="font-semibold text-brand-800 hover:underline"
                            >
                                Visualizza PDF
                            </a>
                            <a
                                href={`${data.pdf_url}?scarica=1`}
                                className="font-semibold text-brand-800 hover:underline"
                            >
                                Scarica
                            </a>
                        </>
                    )}
                </div>
            ) : (
                <p className="text-sm text-neutral-700">
                    Non ancora compilato. Serve per generare il contratto quando
                    il veicolo viene venduto.
                </p>
            )}
        </Card>
    );
}

function Documents({
    base,
    documents,
    limits,
}: {
    base: string;
    documents: Doc[];
    limits: Limits;
}) {
    const form = useForm<{ files: File[]; description: string }>({
        files: [],
        description: "",
    });
    const errors = form.errors as Record<string, string | undefined>;
    const fileError =
        errors.files ??
        Object.entries(errors).find(([k]) => k.startsWith("files."))?.[1];
    const [confirmDelete, setConfirmDelete] = useState<number | null>(null);
    const fileInput = useRef<HTMLInputElement>(null);

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(`${base}/documenti`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                if (fileInput.current) fileInput.current.value = "";
            },
        });
    }

    return (
        <div className="space-y-6">
            <Card title="Documenti di acquisto">
                <p className="mb-4 text-sm text-neutral-600">
                    Documenti privati: restano nel gestionale e non sono mai
                    raggiungibili dal sito. I documenti delle vendite si
                    caricano sulla pratica di vendita.
                </p>
                {documents.length === 0 ? (
                    <EmptyState>
                        Nessun documento di acquisto caricato.
                    </EmptyState>
                ) : (
                    <ul className="divide-y divide-neutral-100">
                        {documents.map((d) => (
                            <li
                                key={d.id}
                                className="flex flex-wrap items-center justify-between gap-3 py-2.5"
                            >
                                <div className="min-w-0">
                                    <a
                                        href={d.url}
                                        className="font-medium text-brand-800 hover:underline"
                                    >
                                        {d.original_name}
                                    </a>
                                    <p className="text-xs text-neutral-600">
                                        {[
                                            d.category_label,
                                            d.description,
                                            formatSize(d.size),
                                            d.uploaded_by,
                                            formatDateTime(d.created_at),
                                        ]
                                            .filter(Boolean)
                                            .join(" · ")}
                                    </p>
                                </div>
                                {d.managed ? (
                                    <span className="text-xs text-neutral-500">
                                        Si aggiorna dallo stato d'uso
                                    </span>
                                ) : confirmDelete === d.id ? (
                                    <span className="flex gap-3 text-sm">
                                        <button
                                            type="button"
                                            className="font-semibold text-red-700"
                                            onClick={() =>
                                                router.delete(
                                                    `${base}/documenti/${d.id}`,
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            Conferma eliminazione
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setConfirmDelete(null)
                                            }
                                        >
                                            Annulla
                                        </button>
                                    </span>
                                ) : (
                                    <button
                                        type="button"
                                        className="text-sm text-neutral-600 hover:text-red-700"
                                        onClick={() => setConfirmDelete(d.id)}
                                    >
                                        Elimina
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
            <Card title="Carica documento di acquisto">
                <form
                    onSubmit={submit}
                    className="grid gap-4 sm:grid-cols-2"
                    noValidate
                >
                    <div>
                        <p className="block text-sm font-medium">File</p>
                        <div className="mt-1 flex flex-wrap items-center gap-3">
                            <input
                                ref={fileInput}
                                id="doc-files"
                                type="file"
                                multiple
                                accept="application/pdf,image/jpeg,image/png"
                                onChange={(e) =>
                                    form.setData(
                                        "files",
                                        Array.from(e.target.files ?? []),
                                    )
                                }
                                className="sr-only"
                            />
                            <label
                                htmlFor="doc-files"
                                className="cursor-pointer rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold hover:bg-neutral-100"
                            >
                                Scegli file
                            </label>
                            <span className="text-sm text-neutral-700">
                                {form.data.files.length === 0
                                    ? "Nessun file scelto"
                                    : form.data.files
                                          .map((f) => f.name)
                                          .join(", ")}
                            </span>
                        </div>
                        <p className="mt-1 text-xs text-neutral-500">
                            {limits.document_formats} · massimo{" "}
                            {limits.document_max_mb.toLocaleString("it-IT")} MB
                            per file
                        </p>
                        {fileError && (
                            <p className="mt-1 text-sm text-red-700">
                                {fileError}
                            </p>
                        )}
                    </div>
                    <Field
                        label="Descrizione"
                        hint="Facoltativa, es. «Contratto di acquisto»."
                        value={form.data.description}
                        onChange={(e) =>
                            form.setData("description", e.target.value)
                        }
                        error={errors.description}
                    />
                    <div>
                        <Button
                            type="submit"
                            disabled={
                                form.processing || form.data.files.length === 0
                            }
                        >
                            Carica
                        </Button>
                    </div>
                </form>
            </Card>
        </div>
    );
}
