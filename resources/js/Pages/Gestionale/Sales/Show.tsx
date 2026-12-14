import { Head, Link, router, useForm, usePage } from "@inertiajs/react";
import { useRef, useState, type FormEvent, type ReactNode } from "react";
import {
    Button,
    Card,
    EmptyState,
    Field,
    Select,
    StatusBadge,
    Textarea,
    formatDate,
    formatDateTime,
} from "../../../Components/ui";
import {
    ContractPanel,
    type ContractPanelData,
} from "../../../Components/contract";
import GestionaleLayout from "../../../Layouts/GestionaleLayout";
import type { SharedProps } from "../../../types";

type Snapshot = {
    customer: {
        id: number;
        name: string;
        kind: string;
        vat_number: string | null;
        tax_code: string | null;
        address: string | null;
    };
    vehicle: {
        title: string;
        make: string | null;
        model: string | null;
        version: string | null;
        plate: string | null;
        vin: string | null;
        registration_year: number | null;
        mileage_km: number | null;
    };
} | null;
type SaleData = {
    id: number;
    status: string;
    status_label: string;
    sale_date: string | null;
    final_price: string | null;
    customer: { id: number; name: string };
    vehicle: { id: number; title: string; plate: string | null };
    documents_count: number;
    can_edit: boolean;
    notes: string | null;
    version: number;
    snapshot: Snapshot;
    confirmed_at: string | null;
    confirmed_by: string | null;
    cancelled_at: string | null;
    cancellation_reason: string | null;
    final_price_input: string;
    customer_current: { id: number; name: string } | null;
    missing: string[];
};
type Doc = {
    id: number;
    description: string | null;
    original_name: string;
    size: number;
    uploaded_by: string | null;
    created_at: string;
    url: string;
};
type Revision = {
    id: number;
    action: string;
    before: Record<string, string | null>;
    after: Record<string, string | null>;
    reason: string;
    user: string | null;
    created_at: string;
};
type Summary = {
    purchase: string | null;
    actual_total: string;
    final_price: string | null;
    gross_difference: string | null;
    estimates_count: number;
} | null;
type Props = {
    sale: SaleData;
    documents: Doc[];
    revisions: Revision[];
    summary: Summary;
    canCorrect: boolean;
    customers: Array<{ value: string; label: string }>;
    limits: { max_mb: number; formats: string };
    contract: ContractPanelData;
};

const formatSize = (b: number) =>
    b < 1024 * 1024
        ? `${Math.max(1, Math.round(b / 1024))} KB`
        : `${(b / 1024 / 1024).toLocaleString("it-IT", { maximumFractionDigits: 1 })} MB`;
const fieldLabels: Record<string, string> = {
    sale_date: "Data di vendita",
    final_price: "Prezzo definitivo",
    customer: "Cliente",
    status: "Stato",
};

function Row({
    label,
    value,
    strong,
}: {
    label: string;
    value: ReactNode;
    strong?: boolean;
}) {
    return (
        <div className="flex justify-between gap-4 py-1.5 text-sm">
            <dt className="text-neutral-600">{label}</dt>
            <dd className={strong ? "font-semibold" : ""}>{value}</dd>
        </div>
    );
}

export default function Show({
    sale,
    documents,
    revisions,
    summary,
    canCorrect,
    customers,
    limits,
    contract,
}: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/pratiche/${sale.id}`;
    const draft = sale.status === "draft";
    const confirmed = sale.status === "confirmed";
    const cancelled = sale.status === "cancelled";
    const [busy, setBusy] = useState(false);
    const [askCancelDraft, setAskCancelDraft] = useState(false);
    const [mode, setMode] = useState<"none" | "correct" | "cancel">("none");
    const snap = sale.snapshot;

    function post(url: string, data: Record<string, unknown> = {}) {
        setBusy(true);
        router.post(
            url,
            { version: sale.version, ...data },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    }

    return (
        <GestionaleLayout
            title={`Pratica n. ${sale.id}`}
            actions={
                sale.can_edit ? (
                    <Link
                        href={`${base}/modifica`}
                        className="rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold hover:bg-neutral-100"
                    >
                        Modifica bozza
                    </Link>
                ) : undefined
            }
        >
            <Head title={`Pratica n. ${sale.id}`} />
            <div className="space-y-6">
                <div className="flex flex-wrap items-center gap-3">
                    <StatusBadge
                        status={sale.status}
                        label={sale.status_label}
                    />
                    <span className="text-sm text-neutral-700">
                        {sale.customer.name} · {sale.vehicle.title}
                        {sale.vehicle.plate ? ` · ${sale.vehicle.plate}` : ""}
                    </span>
                </div>

                {draft && (
                    <Card title="Conferma della vendita">
                        {sale.missing.length > 0 ? (
                            <div className="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                                <p className="font-medium">
                                    Per confermare manca ancora:
                                </p>
                                <ul className="mt-1 list-disc pl-5">
                                    {sale.missing.map((m) => (
                                        <li key={m}>{m}</li>
                                    ))}
                                </ul>
                            </div>
                        ) : (
                            <p className="text-sm text-neutral-700">
                                Confermando, il veicolo passa a{" "}
                                <strong>venduto</strong>, i dati di cliente e
                                veicolo vengono fissati nella pratica e parte il
                                ritiro dagli annunci attivi. Una vendita
                                confermata si corregge solo con una rettifica
                                motivata.
                            </p>
                        )}
                        <div className="mt-4 flex flex-wrap items-center gap-3">
                            <Button
                                type="button"
                                disabled={busy || sale.missing.length > 0}
                                onClick={() => post(`${base}/conferma`)}
                            >
                                Conferma vendita
                            </Button>
                            {askCancelDraft ? (
                                <span className="flex items-center gap-3 text-sm">
                                    <button
                                        type="button"
                                        className="font-semibold text-red-700"
                                        onClick={() =>
                                            post(`${base}/annulla-bozza`)
                                        }
                                    >
                                        Sì, annulla la bozza
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setAskCancelDraft(false)}
                                    >
                                        No
                                    </button>
                                </span>
                            ) : (
                                <button
                                    type="button"
                                    className="text-sm text-neutral-600 hover:text-red-700"
                                    onClick={() => setAskCancelDraft(true)}
                                >
                                    Annulla bozza
                                </button>
                            )}
                        </div>
                    </Card>
                )}

                {cancelled && (
                    <p className="rounded-md border border-neutral-200 bg-neutral-50 px-4 py-3 text-sm text-neutral-700">
                        Pratica annullata il {formatDateTime(sale.cancelled_at)}
                        {sale.cancellation_reason
                            ? `. Motivo: ${sale.cancellation_reason}`
                            : "."}
                    </p>
                )}

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card title="Vendita">
                        <dl className="divide-y divide-neutral-100">
                            <Row
                                label="Data di vendita"
                                value={
                                    sale.sale_date
                                        ? formatDate(sale.sale_date)
                                        : "da indicare"
                                }
                            />
                            <Row
                                label="Prezzo definitivo"
                                value={sale.final_price ?? "da indicare"}
                                strong
                            />
                            {sale.confirmed_at && (
                                <Row
                                    label="Confermata"
                                    value={`${formatDateTime(sale.confirmed_at)}${sale.confirmed_by ? ` · ${sale.confirmed_by}` : ""}`}
                                />
                            )}
                        </dl>
                        {sale.notes && (
                            <p className="mt-3 text-sm whitespace-pre-line text-neutral-700">
                                {sale.notes}
                            </p>
                        )}
                    </Card>
                    <Card
                        title={
                            snap
                                ? "Dati fissati alla conferma"
                                : "Cliente e veicolo"
                        }
                    >
                        {snap ? (
                            <dl className="divide-y divide-neutral-100">
                                <Row
                                    label="Cliente"
                                    value={snap.customer.name}
                                />
                                {snap.customer.vat_number && (
                                    <Row
                                        label="P.IVA"
                                        value={snap.customer.vat_number}
                                    />
                                )}
                                {snap.customer.tax_code && (
                                    <Row
                                        label="Codice fiscale"
                                        value={snap.customer.tax_code}
                                    />
                                )}
                                {snap.customer.address && (
                                    <Row
                                        label="Indirizzo"
                                        value={snap.customer.address}
                                    />
                                )}
                                <Row
                                    label="Veicolo"
                                    value={snap.vehicle.title}
                                />
                                {snap.vehicle.plate && (
                                    <Row
                                        label="Targa"
                                        value={snap.vehicle.plate}
                                    />
                                )}
                                {snap.vehicle.vin && (
                                    <Row
                                        label="Telaio"
                                        value={snap.vehicle.vin}
                                    />
                                )}
                                {snap.vehicle.mileage_km !== null && (
                                    <Row
                                        label="Chilometri"
                                        value={`${snap.vehicle.mileage_km.toLocaleString("it-IT")} km`}
                                    />
                                )}
                            </dl>
                        ) : (
                            <dl className="divide-y divide-neutral-100">
                                <Row
                                    label="Cliente"
                                    value={sale.customer.name}
                                />
                                <Row
                                    label="Veicolo"
                                    value={sale.vehicle.title}
                                />
                            </dl>
                        )}
                        <div className="mt-3 flex flex-wrap gap-4 text-sm">
                            {sale.customer_current && (
                                <Link
                                    href={`${gestionalePath}/clienti/${sale.customer_current.id}`}
                                    className="text-brand-800 hover:underline"
                                >
                                    Scheda cliente
                                </Link>
                            )}
                            <Link
                                href={`${gestionalePath}/veicoli/${sale.vehicle.id}`}
                                className="text-brand-800 hover:underline"
                            >
                                Scheda veicolo
                            </Link>
                        </div>
                        {snap && (
                            <p className="mt-2 text-xs text-neutral-500">
                                Le modifiche successive all'anagrafica del
                                cliente non cambiano questi dati.
                            </p>
                        )}
                    </Card>
                </div>

                {summary && (
                    <Card title="Riepilogo economico">
                        <dl className="divide-y divide-neutral-100">
                            <Row
                                label="Prezzo definitivo"
                                value={summary.final_price ?? "—"}
                            />
                            <Row
                                label="Prezzo di acquisto"
                                value={summary.purchase ?? "—"}
                            />
                            <Row
                                label="Costi effettivi (IVA inclusa)"
                                value={summary.actual_total}
                            />
                            <Row
                                label="Differenza gestionale lorda"
                                value={summary.gross_difference ?? "—"}
                                strong
                            />
                        </dl>
                        <p className="mt-3 text-xs text-neutral-500">
                            Prezzo definitivo meno acquisto e costi effettivi. È
                            un indicatore interno, non un utile fiscale.
                            {summary.estimates_count > 0
                                ? ` Esclusi ${summary.estimates_count} preventivi non ancora effettivi.`
                                : ""}
                        </p>
                    </Card>
                )}

                <ContractPanel base={base} data={contract} limits={limits} />

                <SaleDocuments
                    base={base}
                    documents={documents}
                    limits={limits}
                    canAdd={!cancelled}
                    canDelete={draft || canCorrect}
                />

                {confirmed && canCorrect && (
                    <Card title="Rettifica o annullamento">
                        <p className="text-sm text-neutral-700">
                            Ogni rettifica richiede un motivo e resta nello
                            storico con i valori precedenti.
                        </p>
                        {mode === "none" && (
                            <div className="mt-4 flex flex-wrap gap-3">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() => setMode("correct")}
                                >
                                    Rettifica vendita
                                </Button>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() => setMode("cancel")}
                                >
                                    Annulla vendita
                                </Button>
                            </div>
                        )}
                        {mode === "correct" && (
                            <CorrectForm
                                sale={sale}
                                base={base}
                                customers={customers}
                                onClose={() => setMode("none")}
                            />
                        )}
                        {mode === "cancel" && (
                            <CancelForm
                                sale={sale}
                                base={base}
                                onClose={() => setMode("none")}
                            />
                        )}
                    </Card>
                )}

                {revisions.length > 0 && (
                    <Card title="Storico rettifiche">
                        <ul className="divide-y divide-neutral-100">
                            {revisions.map((r) => (
                                <li key={r.id} className="py-3 text-sm">
                                    <p className="font-medium">
                                        {r.action === "cancellation"
                                            ? "Annullamento"
                                            : "Rettifica"}{" "}
                                        · {formatDateTime(r.created_at)}
                                        {r.user ? ` · ${r.user}` : ""}
                                    </p>
                                    <p className="text-neutral-700">
                                        Motivo: {r.reason}
                                    </p>
                                    <ul className="mt-1 text-xs text-neutral-600">
                                        {Object.keys(r.after)
                                            .filter(
                                                (k) =>
                                                    r.before[k] !== r.after[k],
                                            )
                                            .map((k) => (
                                                <li key={k}>
                                                    {fieldLabels[k] ?? k}:{" "}
                                                    {r.before[k] ?? "—"} →{" "}
                                                    {r.after[k] ?? "—"}
                                                </li>
                                            ))}
                                    </ul>
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}
            </div>
        </GestionaleLayout>
    );
}

function CorrectForm({
    sale,
    base,
    customers,
    onClose,
}: {
    sale: SaleData;
    base: string;
    customers: Array<{ value: string; label: string }>;
    onClose: () => void;
}) {
    const form = useForm({
        version: sale.version,
        sale_date: sale.sale_date ?? "",
        final_price: sale.final_price_input,
        customer_id: String(sale.customer_current?.id ?? sale.customer.id),
        reason: "",
    });
    const e = form.errors as Record<string, string | undefined>;
    function submit(ev: FormEvent) {
        ev.preventDefault();
        form.post(`${base}/rettifica`, {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }
    return (
        <form
            onSubmit={submit}
            className="mt-4 grid gap-4 sm:grid-cols-3"
            noValidate
        >
            <Field
                label="Data di vendita"
                type="date"
                value={form.data.sale_date}
                onChange={(x) => form.setData("sale_date", x.target.value)}
                error={e.sale_date}
            />
            <Field
                label="Prezzo definitivo (€)"
                inputMode="decimal"
                value={form.data.final_price}
                onChange={(x) => form.setData("final_price", x.target.value)}
                error={e.final_price}
            />
            <Select
                label="Cliente"
                value={form.data.customer_id}
                options={customers}
                onChange={(x) => form.setData("customer_id", x.target.value)}
                error={e.customer_id}
            />
            <div className="sm:col-span-3">
                <Textarea
                    label="Motivo della rettifica"
                    rows={2}
                    value={form.data.reason}
                    onChange={(x) => form.setData("reason", x.target.value)}
                    error={e.reason}
                />
            </div>
            <div className="flex gap-3 sm:col-span-3">
                <Button type="submit" disabled={form.processing}>
                    Registra rettifica
                </Button>
                <Button type="button" variant="secondary" onClick={onClose}>
                    Chiudi
                </Button>
            </div>
        </form>
    );
}

function CancelForm({
    sale,
    base,
    onClose,
}: {
    sale: SaleData;
    base: string;
    onClose: () => void;
}) {
    const form = useForm({ version: sale.version, reason: "" });
    function submit(ev: FormEvent) {
        ev.preventDefault();
        form.post(`${base}/annulla`, {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }
    return (
        <form onSubmit={submit} className="mt-4 space-y-4" noValidate>
            <p className="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                Il veicolo torna in vendita. Gli annunci non vengono
                ripubblicati in automatico: andranno riattivati a mano.
            </p>
            <Textarea
                label="Motivo dell'annullamento"
                rows={2}
                value={form.data.reason}
                onChange={(x) => form.setData("reason", x.target.value)}
                error={form.errors.reason}
            />
            <div className="flex gap-3">
                <Button
                    type="submit"
                    variant="danger"
                    disabled={form.processing}
                >
                    Annulla la vendita
                </Button>
                <Button type="button" variant="secondary" onClick={onClose}>
                    Chiudi
                </Button>
            </div>
        </form>
    );
}

function SaleDocuments({
    base,
    documents,
    limits,
    canAdd,
    canDelete,
}: {
    base: string;
    documents: Doc[];
    limits: Props["limits"];
    canAdd: boolean;
    canDelete: boolean;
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
        <Card title="Allegati della pratica">
            <p className="mb-4 text-sm text-neutral-600">
                Documenti d'identità, ricevute e altri file: restano privati nel
                gestionale e compaiono anche nelle schede di cliente e veicolo.
            </p>
            {documents.length === 0 ? (
                <EmptyState>Nessun allegato.</EmptyState>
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
                                        d.description,
                                        formatSize(d.size),
                                        d.uploaded_by,
                                        formatDateTime(d.created_at),
                                    ]
                                        .filter(Boolean)
                                        .join(" · ")}
                                </p>
                            </div>
                            {canDelete &&
                                (confirmDelete === d.id ? (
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
                                ))}
                        </li>
                    ))}
                </ul>
            )}
            {canAdd && (
                <form
                    onSubmit={submit}
                    className="mt-5 grid gap-4 border-t border-neutral-100 pt-5 sm:grid-cols-2"
                    noValidate
                >
                    <div>
                        <p className="block text-sm font-medium">
                            Aggiungi file
                        </p>
                        <div className="mt-1 flex flex-wrap items-center gap-3">
                            <input
                                ref={fileInput}
                                id="sale-files"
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
                                htmlFor="sale-files"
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
                            {limits.formats} · massimo{" "}
                            {limits.max_mb.toLocaleString("it-IT")} MB per file
                        </p>
                        {fileError && (
                            <p className="mt-1 text-sm text-red-700">
                                {fileError}
                            </p>
                        )}
                    </div>
                    <Field
                        label="Descrizione"
                        hint="Facoltativa, es. «Contratto di vendita»."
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
            )}
        </Card>
    );
}
