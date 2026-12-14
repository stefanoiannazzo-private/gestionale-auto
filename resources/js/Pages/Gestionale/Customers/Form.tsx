import { Head, Link, useForm, usePage } from "@inertiajs/react";
import type { FormEvent } from "react";
import AddressFields, {
    toAddress,
    type Address,
} from "../../../Components/AddressFields";
import DuplicatesWarning from "../../../Components/DuplicatesWarning";
import {
    Button,
    Card,
    Checkbox,
    Field,
    Textarea,
    cx,
} from "../../../Components/ui";
import GestionaleLayout from "../../../Layouts/GestionaleLayout";
import type { SharedProps } from "../../../types";

type CustomerData = {
    id: number;
    name: string;
    kind: string;
    first_name: string | null;
    last_name: string | null;
    company_name: string | null;
    contact_name: string | null;
    vat_number: string | null;
    tax_code: string | null;
    birth_place: string | null;
    birth_date: string | null;
    email: string | null;
    phone: string | null;
    domicile_same_as_residence: boolean;
    notes: string | null;
    address: Partial<Address> | null;
    domicile: Partial<Address> | null;
};

export default function Form({ customer }: { customer: CustomerData | null }) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/clienti`;
    const form = useForm({
        kind: customer?.kind ?? "private",
        first_name: customer?.first_name ?? "",
        last_name: customer?.last_name ?? "",
        company_name: customer?.company_name ?? "",
        contact_name: customer?.contact_name ?? "",
        vat_number: customer?.vat_number ?? "",
        tax_code: customer?.tax_code ?? "",
        birth_place: customer?.birth_place ?? "",
        birth_date: customer?.birth_date ?? "",
        email: customer?.email ?? "",
        phone: customer?.phone ?? "",
        domicile_same_as_residence:
            customer?.domicile_same_as_residence ?? true,
        notes: customer?.notes ?? "",
        address: toAddress(customer?.address),
        domicile: toAddress(customer?.domicile),
        confirm_duplicates: false,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const isCompany = form.data.kind === "company";

    function submit(e: FormEvent) {
        e.preventDefault();
        if (customer)
            form.put(`${base}/${customer.id}`, { preserveScroll: true });
        else form.post(base, { preserveScroll: true });
    }

    const text = (
        key:
            | "first_name"
            | "last_name"
            | "company_name"
            | "contact_name"
            | "vat_number"
            | "tax_code"
            | "email"
            | "phone"
            | "birth_place"
            | "birth_date",
    ) => ({
        value: form.data[key],
        onChange: (e: { target: { value: string } }) =>
            form.setData(key, e.target.value),
        error: errors[key],
    });

    const title = customer ? `Modifica ${customer.name}` : "Nuovo cliente";

    return (
        <GestionaleLayout title={title}>
            <Head title={title} />
            <form onSubmit={submit} className="space-y-6" noValidate>
                <DuplicatesWarning
                    raw={errors.duplicates}
                    baseUrl={base}
                    confirmed={form.data.confirm_duplicates}
                    onConfirm={(v) => form.setData("confirm_duplicates", v)}
                />

                <Card title="Tipo di soggetto">
                    <fieldset>
                        <legend className="sr-only">Tipo di soggetto</legend>
                        <div className="flex gap-3">
                            {[
                                { v: "private", l: "Privato" },
                                { v: "company", l: "Azienda" },
                            ].map((o) => (
                                <label
                                    key={o.v}
                                    className={cx(
                                        "cursor-pointer rounded-md border px-4 py-2 text-sm font-medium",
                                        form.data.kind === o.v
                                            ? "border-brand-700 bg-brand-50 text-brand-800"
                                            : "border-neutral-300",
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name="kind"
                                        value={o.v}
                                        checked={form.data.kind === o.v}
                                        onChange={() =>
                                            form.setData("kind", o.v)
                                        }
                                        className="sr-only"
                                    />
                                    {o.l}
                                </label>
                            ))}
                        </div>
                    </fieldset>
                </Card>

                <Card title="Anagrafica">
                    {isCompany ? (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Ragione sociale"
                                required
                                className="sm:col-span-2"
                                {...text("company_name")}
                            />
                            <Field
                                label="Partita IVA"
                                required
                                hint="11 cifre; per soggetti esteri con prefisso paese (es. DE…)."
                                {...text("vat_number")}
                            />
                            <Field
                                label="Referente"
                                hint="Facoltativo."
                                {...text("contact_name")}
                            />
                        </div>
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Nome"
                                required
                                autoComplete="off"
                                {...text("first_name")}
                            />
                            <Field
                                label="Cognome"
                                required
                                autoComplete="off"
                                {...text("last_name")}
                            />
                        </div>
                    )}
                </Card>

                <Card title="Contatti e dati aggiuntivi">
                    <p className="mb-3 text-xs text-neutral-500">
                        Campi facoltativi.
                    </p>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="Telefono" type="tel" {...text("phone")} />
                        <Field label="Email" type="email" {...text("email")} />
                        <Field label="Codice fiscale" {...text("tax_code")} />
                        {!isCompany && (
                            <>
                                <Field
                                    label="Luogo di nascita"
                                    hint="Per il contratto, es. «Torino (TO)»."
                                    {...text("birth_place")}
                                />
                                <Field
                                    label="Data di nascita"
                                    type="date"
                                    {...text("birth_date")}
                                />
                            </>
                        )}
                    </div>
                </Card>

                <Card title={isCompany ? "Sede" : "Residenza"}>
                    <AddressFields
                        prefix="address"
                        required
                        value={form.data.address}
                        onChange={(a) => form.setData("address", a)}
                        errors={errors}
                    />
                    {!isCompany && (
                        <div className="mt-5 space-y-4">
                            <Checkbox
                                label="Il domicilio coincide con la residenza"
                                checked={form.data.domicile_same_as_residence}
                                onChange={(v) =>
                                    form.setData(
                                        "domicile_same_as_residence",
                                        v,
                                    )
                                }
                            />
                            {!form.data.domicile_same_as_residence && (
                                <div className="rounded-md border border-neutral-200 p-4">
                                    <p className="mb-3 text-sm font-semibold">
                                        Domicilio
                                    </p>
                                    <AddressFields
                                        prefix="domicile"
                                        required
                                        value={form.data.domicile}
                                        onChange={(a) =>
                                            form.setData("domicile", a)
                                        }
                                        errors={errors}
                                    />
                                </div>
                            )}
                        </div>
                    )}
                </Card>

                <Card title="Note interne">
                    <Textarea
                        label="Note"
                        hint="Visibili solo nel gestionale, mai sul sito."
                        rows={4}
                        value={form.data.notes}
                        onChange={(e) => form.setData("notes", e.target.value)}
                        error={errors.notes}
                    />
                </Card>

                <div className="flex items-center gap-3">
                    <Button type="submit" disabled={form.processing}>
                        {customer ? "Salva modifiche" : "Registra cliente"}
                    </Button>
                    <Link
                        href={customer ? `${base}/${customer.id}` : base}
                        className="text-sm text-neutral-600 hover:underline"
                    >
                        Annulla
                    </Link>
                </div>
            </form>
        </GestionaleLayout>
    );
}
