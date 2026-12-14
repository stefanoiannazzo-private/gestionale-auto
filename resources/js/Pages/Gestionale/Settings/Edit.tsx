import { Head, router, useForm } from "@inertiajs/react";
import { useState, type FormEvent } from "react";
import {
    Button,
    Card,
    Checkbox,
    Field,
    Textarea,
} from "../../../Components/ui";
import GestionaleLayout from "../../../Layouts/GestionaleLayout";

type Settings = {
    display_name: string | null;
    legal_name: string | null;
    vat_number: string | null;
    iban: string | null;
    email: string | null;
    phone: string | null;
    whatsapp: string | null;
    address_street: string | null;
    address_city: string | null;
    address_province: string | null;
    address_postal_code: string | null;
    opening_hours: string | null;
    about: string | null;
    show_negotiating_on_site: boolean;
    tagline: string | null;
    privacy_text: string | null;
    cookie_text: string | null;
};

export default function Edit({
    settings,
    logoUrl,
    siteUrl,
}: {
    settings: Settings;
    logoUrl: string | null;
    siteUrl: string;
}) {
    const form = useForm({
        display_name: settings.display_name ?? "",
        legal_name: settings.legal_name ?? "",
        vat_number: settings.vat_number ?? "",
        iban: settings.iban ?? "",
        email: settings.email ?? "",
        phone: settings.phone ?? "",
        whatsapp: settings.whatsapp ?? "",
        address_street: settings.address_street ?? "",
        address_city: settings.address_city ?? "",
        address_province: settings.address_province ?? "",
        address_postal_code: settings.address_postal_code ?? "",
        opening_hours: settings.opening_hours ?? "",
        about: settings.about ?? "",
        show_negotiating_on_site: settings.show_negotiating_on_site,
        tagline: settings.tagline ?? "",
        privacy_text: settings.privacy_text ?? "",
        cookie_text: settings.cookie_text ?? "",
    });
    const [logoError, setLogoError] = useState<string | null>(null);
    const [logoBusy, setLogoBusy] = useState(false);

    function uploadLogo(file: File | undefined) {
        if (!file) return;
        setLogoError(null);
        setLogoBusy(true);
        router.post(
            `${window.location.pathname}/logo`,
            { logo: file },
            {
                forceFormData: true,
                preserveScroll: true,
                onError: (e) =>
                    setLogoError(e.logo ?? "Caricamento non riuscito."),
                onFinish: () => setLogoBusy(false),
            },
        );
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        form.put(window.location.pathname, { preserveScroll: true });
    }

    const text = (
        key: Exclude<keyof typeof form.data, "show_negotiating_on_site">,
    ) => ({
        value: form.data[key],
        onChange: (e: { target: { value: string } }) =>
            form.setData(key, e.target.value),
        error: form.errors[key],
    });

    return (
        <GestionaleLayout title="Impostazioni">
            <Head title="Impostazioni" />
            <div className="mb-6">
                <Card
                    title="Logo del sito"
                    actions={
                        <a
                            href={siteUrl}
                            target="_blank"
                            rel="noreferrer"
                            className="text-sm font-medium text-brand-800 underline"
                        >
                            Apri il sito
                        </a>
                    }
                >
                    <div className="flex flex-wrap items-center gap-6">
                        <div className="flex h-20 w-48 items-center justify-center rounded-md border border-dashed border-neutral-300 bg-neutral-50">
                            {logoUrl ? (
                                <img
                                    src={logoUrl}
                                    alt="Logo attuale"
                                    className="max-h-16 max-w-44 object-contain"
                                />
                            ) : (
                                <span className="text-xs text-neutral-500">
                                    Nessun logo: il sito mostra il nome
                                </span>
                            )}
                        </div>
                        <div className="space-y-2">
                            <label className="inline-flex cursor-pointer items-center rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">
                                {logoBusy
                                    ? "Caricamento…"
                                    : logoUrl
                                      ? "Sostituisci logo"
                                      : "Carica logo"}
                                <input
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    className="sr-only"
                                    disabled={logoBusy}
                                    onChange={(e) =>
                                        uploadLogo(e.target.files?.[0])
                                    }
                                />
                            </label>
                            {logoUrl && (
                                <Button
                                    type="button"
                                    variant="secondary"
                                    className="ml-2"
                                    onClick={() =>
                                        router.delete(
                                            `${window.location.pathname}/logo`,
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Rimuovi
                                </Button>
                            )}
                            <p className="text-xs text-neutral-500">
                                PNG, JPEG o WebP, massimo 2 MB. Meglio
                                orizzontale con sfondo trasparente.
                            </p>
                            {logoError && (
                                <p className="text-sm text-red-700">
                                    {logoError}
                                </p>
                            )}
                        </div>
                    </div>
                </Card>
            </div>
            <form onSubmit={submit} className="space-y-6" noValidate>
                <p className="text-sm text-neutral-600">
                    Questi dati verranno usati dal sito pubblico (pagine Chi
                    siamo e Contatti). Compila solo informazioni reali: i campi
                    vuoti non vengono mostrati.
                </p>
                <Card title="Azienda">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="Nome mostrato sul sito"
                            {...text("display_name")}
                        />
                        <Field
                            label="Slogan"
                            hint="Una riga sotto il nome nella home. Facoltativo."
                            maxLength={160}
                            {...text("tagline")}
                        />
                        <Field
                            label="Ragione sociale"
                            {...text("legal_name")}
                        />
                        <Field label="Partita IVA" {...text("vat_number")} />
                        <Field
                            label="IBAN"
                            hint="Compare nell'intestazione di contratto e stato d'uso."
                            {...text("iban")}
                        />
                    </div>
                </Card>
                <Card title="Contatti">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="Email" type="email" {...text("email")} />
                        <Field label="Telefono" type="tel" {...text("phone")} />
                        <Field
                            label="WhatsApp"
                            type="tel"
                            hint="Mostrato solo se compilato."
                            {...text("whatsapp")}
                        />
                    </div>
                </Card>
                <Card title="Sede">
                    <div className="grid gap-4 sm:grid-cols-6">
                        <Field
                            label="Indirizzo"
                            className="sm:col-span-6"
                            {...text("address_street")}
                        />
                        <Field
                            label="Comune"
                            className="sm:col-span-3"
                            {...text("address_city")}
                        />
                        <Field
                            label="Provincia"
                            className="sm:col-span-1"
                            maxLength={4}
                            {...text("address_province")}
                        />
                        <Field
                            label="CAP"
                            className="sm:col-span-2"
                            inputMode="numeric"
                            {...text("address_postal_code")}
                        />
                        <Textarea
                            label="Orari"
                            rows={4}
                            className="sm:col-span-6"
                            {...text("opening_hours")}
                        />
                    </div>
                </Card>
                <Card title="Presentazione e sito">
                    <Textarea label="Chi siamo" rows={6} {...text("about")} />
                    <div className="mt-4">
                        <Checkbox
                            label="Mostra sul sito i veicoli «in trattativa» con il relativo badge"
                            hint="Se disattivato, i veicoli in trattativa non compaiono nel catalogo pubblico."
                            checked={form.data.show_negotiating_on_site}
                            onChange={(v) =>
                                form.setData("show_negotiating_on_site", v)
                            }
                        />
                    </div>
                </Card>
                <Card title="Testi legali del sito">
                    <p className="mb-4 text-sm text-neutral-600">
                        Incolla qui i testi forniti dal consulente. Finché un
                        campo è vuoto, la pagina sul sito mostra un avviso che
                        il testo è in preparazione, con l&apos;email di
                        contatto.
                    </p>
                    <div className="space-y-4">
                        <Textarea
                            label="Informativa privacy"
                            rows={8}
                            {...text("privacy_text")}
                        />
                        <Textarea
                            label="Informativa cookie"
                            rows={6}
                            hint="Il sito usa solo cookie tecnici: nessun banner di consenso necessario finché non si aggiungono strumenti di tracciamento."
                            {...text("cookie_text")}
                        />
                    </div>
                </Card>
                <Button type="submit" disabled={form.processing}>
                    Salva impostazioni
                </Button>
            </form>
        </GestionaleLayout>
    );
}
