import { Head, Link, useForm, usePage } from "@inertiajs/react";
import type { FormEvent } from "react";
import {
    Button,
    Card,
    Field,
    Textarea,
    formatDateTime,
} from "../../../Components/ui";
import GestionaleLayout from "../../../Layouts/GestionaleLayout";
import type { SharedProps } from "../../../types";

type Report = {
    revision_due: string;
    bodywork: string;
    glass: string;
    tyres: string;
    interior: string;
    engine_grade: string;
    gearbox_grade: string;
    differential_grade: string;
    notes: string;
};
type Props = {
    vehicle: {
        id: number;
        title: string;
        make: string | null;
        model: string | null;
        fuel: string | null;
        plate: string | null;
        km: string | null;
        first_registration: string | null;
    };
    report: Report;
    saved_at: string | null;
    works: string[];
    pdf_url: string | null;
};

const GRADES = [
    { value: "A", label: "Veicolo nuovo da immatricolare", pct: "100%" },
    { value: "B", label: "Usato max 5 anni o 100.000 km", pct: "50%" },
    { value: "C", label: "Max 15 anni o 150.000 km", pct: "25%" },
    { value: "D", label: "Oltre 15 anni o 150.000 km", pct: "10%" },
    { value: "E", label: "Veicolo guasto", pct: "guasto" },
];
const PARTS: Array<{
    key: "engine_grade" | "gearbox_grade" | "differential_grade";
    label: string;
}> = [
    { key: "engine_grade", label: "Motore" },
    { key: "gearbox_grade", label: "Cambio" },
    { key: "differential_grade", label: "Differenziale" },
];

function Fixed({ label, value }: { label: string; value: string | null }) {
    return (
        <div className="flex justify-between gap-4 py-1.5 text-sm">
            <dt className="text-neutral-600">{label}</dt>
            <dd className={value ? "font-medium" : "text-amber-800"}>
                {value ?? "manca nella scheda veicolo"}
            </dd>
        </div>
    );
}

export default function ConditionReport({
    vehicle,
    report,
    saved_at,
    works,
    pdf_url,
}: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const back = `${gestionalePath}/veicoli/${vehicle.id}`;
    const form = useForm<Report>(report);
    const e = form.errors as Record<string, string | undefined>;

    function submit(ev: FormEvent) {
        ev.preventDefault();
        form.put(`${back}/stato-uso`, { preserveScroll: true });
    }

    return (
        <GestionaleLayout
            title="Stato d'uso del veicolo"
            actions={
                <Link
                    href={back}
                    className="rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold hover:bg-neutral-100"
                >
                    Torna al veicolo
                </Link>
            }
        >
            <Head title={`Stato d'uso · ${vehicle.title}`} />
            <form onSubmit={submit} className="space-y-6" noValidate>
                <p className="text-sm text-neutral-700">
                    {vehicle.title}
                    {vehicle.plate ? ` · ${vehicle.plate}` : ""}
                    {saved_at
                        ? ` · ultimo salvataggio ${formatDateTime(saved_at)}`
                        : " · non ancora compilato"}
                </p>

                {pdf_url && (
                    <div className="flex flex-wrap items-center gap-3 rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-950">
                        <span>
                            Il PDF dello stato d'uso è pronto ed è tra i
                            documenti del veicolo.
                        </span>
                        <a
                            href={pdf_url}
                            target="_blank"
                            rel="noopener"
                            className="font-semibold text-brand-800 hover:underline"
                        >
                            Visualizza
                        </a>
                        <a
                            href={`${pdf_url}?scarica=1`}
                            className="font-semibold text-brand-800 hover:underline"
                        >
                            Scarica PDF
                        </a>
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card title="Dati del veicolo">
                        <dl className="divide-y divide-neutral-100">
                            <Fixed label="Marca" value={vehicle.make} />
                            <Fixed label="Modello" value={vehicle.model} />
                            <Fixed label="Alimentazione" value={vehicle.fuel} />
                            <Fixed label="Targa" value={vehicle.plate} />
                            <Fixed label="Km" value={vehicle.km} />
                            <Fixed
                                label="Prima immatricolazione"
                                value={vehicle.first_registration}
                            />
                        </dl>
                        <p className="mt-2 text-xs text-neutral-500">
                            Presi dalla scheda del veicolo: si correggono da
                            «Modifica».
                        </p>
                        <div className="mt-4 max-w-48">
                            <Field
                                label="Scadenza revisione"
                                hint="MM/AAAA"
                                placeholder="03/2027"
                                value={form.data.revision_due}
                                onChange={(x) =>
                                    form.setData("revision_due", x.target.value)
                                }
                                error={e.revision_due}
                            />
                        </div>
                    </Card>
                    <Card title="Controlli a vista">
                        <div className="space-y-4">
                            <Field
                                label="Carrozzeria"
                                value={form.data.bodywork}
                                onChange={(x) =>
                                    form.setData("bodywork", x.target.value)
                                }
                                error={e.bodywork}
                            />
                            <Field
                                label="Cristalli"
                                value={form.data.glass}
                                onChange={(x) =>
                                    form.setData("glass", x.target.value)
                                }
                                error={e.glass}
                            />
                            <Field
                                label="Stato gomme"
                                value={form.data.tyres}
                                onChange={(x) =>
                                    form.setData("tyres", x.target.value)
                                }
                                error={e.tyres}
                            />
                            <Field
                                label="Interni"
                                value={form.data.interior}
                                onChange={(x) =>
                                    form.setData("interior", x.target.value)
                                }
                                error={e.interior}
                            />
                        </div>
                    </Card>
                </div>

                <Card title="Verifiche tecniche">
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[32rem] text-sm">
                            <thead>
                                <tr className="text-left text-neutral-600">
                                    <th className="py-2 pr-4 font-medium">
                                        Componente
                                    </th>
                                    {GRADES.map((g) => (
                                        <th
                                            key={g.value}
                                            className="px-2 py-2 text-center font-medium"
                                            title={g.label}
                                        >
                                            {g.value}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-100">
                                {PARTS.map((p) => (
                                    <tr key={p.key}>
                                        <th
                                            scope="row"
                                            className="py-2 pr-4 text-left font-medium"
                                        >
                                            {p.label}
                                        </th>
                                        {GRADES.map((g) => (
                                            <td
                                                key={g.value}
                                                className="px-2 py-2 text-center"
                                            >
                                                <input
                                                    type="radio"
                                                    name={p.key}
                                                    value={g.value}
                                                    aria-label={`${p.label}: ${g.value}`}
                                                    checked={
                                                        form.data[p.key] ===
                                                        g.value
                                                    }
                                                    onChange={() =>
                                                        form.setData(
                                                            p.key,
                                                            g.value,
                                                        )
                                                    }
                                                    className="h-4 w-4 accent-brand-700"
                                                />
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <ul className="mt-3 grid gap-1 text-xs text-neutral-600 sm:grid-cols-2">
                        {GRADES.map((g) => (
                            <li key={g.value}>
                                <strong>{g.value}</strong> · {g.label} ({g.pct})
                            </li>
                        ))}
                    </ul>
                </Card>

                <Card title="Note">
                    <p className="text-sm font-medium">
                        Lavorazioni completate (inserite in automatico)
                    </p>
                    {works.length > 0 ? (
                        <ul className="mt-1 list-disc pl-5 text-sm text-neutral-700">
                            {works.map((w) => (
                                <li key={w}>{w}</li>
                            ))}
                        </ul>
                    ) : (
                        <p className="mt-1 text-sm text-neutral-500">
                            Nessuna lavorazione completata su questo veicolo.
                        </p>
                    )}
                    <div className="mt-4">
                        <Textarea
                            label="Note aggiuntive"
                            hint="Facoltative, compaiono sotto le lavorazioni."
                            rows={3}
                            value={form.data.notes}
                            onChange={(x) =>
                                form.setData("notes", x.target.value)
                            }
                            error={e.notes}
                        />
                    </div>
                </Card>

                <div className="flex flex-wrap items-center gap-3">
                    <Button type="submit" disabled={form.processing}>
                        Salva e genera PDF
                    </Button>
                    <span className="text-xs text-neutral-500">
                        Ogni salvataggio rigenera il PDF con i dati aggiornati.
                    </span>
                </div>
            </form>
        </GestionaleLayout>
    );
}
