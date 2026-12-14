import { Head, Link, router, usePage } from "@inertiajs/react";
import { SaleHistory, type SaleHistoryRow } from "../../../Components/sales";
import {
    Button,
    Card,
    formatDate,
    formatDateTime,
} from "../../../Components/ui";
import GestionaleLayout from "../../../Layouts/GestionaleLayout";
import type { SharedProps } from "../../../types";

type Props = {
    customer: {
        id: number;
        name: string;
        kind: string;
        kind_label: string;
        contact_name: string | null;
        vat_number: string | null;
        tax_code: string | null;
        birth_place: string | null;
        birth_date: string | null;
        email: string | null;
        phone: string | null;
        notes: string | null;
        archived_at: string | null;
        created_at: string | null;
        addresses: Array<{ type_label: string; line: string }>;
    };
    sales: SaleHistoryRow[];
    salesAvailable: boolean;
    canSales: boolean;
};

function Item({ label, value }: { label: string; value: string | null }) {
    return (
        <div>
            <dt className="text-xs text-neutral-500">{label}</dt>
            <dd className="text-sm">{value || "—"}</dd>
        </div>
    );
}

export default function Show({
    customer,
    sales,
    salesAvailable,
    canSales,
}: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const url = `${gestionalePath}/clienti/${customer.id}`;
    return (
        <GestionaleLayout
            title={customer.name}
            actions={
                <div className="flex gap-2">
                    <Link
                        href={`${url}/modifica`}
                        className="rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800"
                    >
                        Modifica
                    </Link>
                    {customer.archived_at ? (
                        <Button
                            variant="secondary"
                            type="button"
                            onClick={() =>
                                router.post(
                                    `${url}/ripristina`,
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Ripristina
                        </Button>
                    ) : (
                        <Button
                            variant="secondary"
                            type="button"
                            onClick={() =>
                                router.post(
                                    `${url}/archivia`,
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Archivia
                        </Button>
                    )}
                </div>
            }
        >
            <Head title={customer.name} />
            {customer.archived_at && (
                <p className="rounded-md border border-neutral-300 bg-neutral-100 px-4 py-2 text-sm">
                    Cliente archiviato il {formatDateTime(customer.archived_at)}
                    : non compare negli elenchi.
                </p>
            )}

            <Card title="Anagrafica">
                <dl className="grid gap-4 sm:grid-cols-3">
                    <Item label="Tipo" value={customer.kind_label} />
                    {customer.vat_number !== null && (
                        <Item label="Partita IVA" value={customer.vat_number} />
                    )}
                    {customer.contact_name !== null && (
                        <Item label="Referente" value={customer.contact_name} />
                    )}
                    <Item label="Codice fiscale" value={customer.tax_code} />
                    {customer.kind !== "company" && (
                        <Item label="Nato a" value={customer.birth_place} />
                    )}
                    {customer.kind !== "company" && (
                        <Item
                            label="Data di nascita"
                            value={
                                customer.birth_date
                                    ? formatDate(customer.birth_date)
                                    : null
                            }
                        />
                    )}
                    <Item label="Telefono" value={customer.phone} />
                    <Item label="Email" value={customer.email} />
                </dl>
            </Card>

            <Card title="Indirizzi">
                <dl className="space-y-3">
                    {customer.addresses.map((a) => (
                        <Item
                            key={a.type_label}
                            label={a.type_label}
                            value={a.line}
                        />
                    ))}
                    {customer.addresses.length === 1 &&
                        customer.kind_label === "Privato" && (
                            <p className="text-xs text-neutral-500">
                                Il domicilio coincide con la residenza.
                            </p>
                        )}
                </dl>
            </Card>

            {customer.notes && (
                <Card title="Note interne">
                    <p className="whitespace-pre-line text-sm">
                        {customer.notes}
                    </p>
                </Card>
            )}

            <Card
                title="Storico vendite"
                actions={
                    canSales && !customer.archived_at ? (
                        <Link
                            href={`${gestionalePath}/pratiche/nuova?cliente=${customer.id}`}
                            className="rounded-md border border-neutral-300 px-3 py-1.5 text-sm hover:bg-neutral-50"
                        >
                            Nuova pratica
                        </Link>
                    ) : undefined
                }
            >
                {salesAvailable && (
                    <SaleHistory
                        sales={sales}
                        base={gestionalePath}
                        show="vehicle"
                        empty="Nessuna pratica di vendita. Gli allegati si caricano sulla singola pratica, mai sul cliente."
                    />
                )}
            </Card>
        </GestionaleLayout>
    );
}
