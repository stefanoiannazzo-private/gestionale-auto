import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, Card, EmptyState, formatDateTime } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../../types';

type Props = {
    supplier: {
        id: number;
        company_name: string;
        address_line: string;
        vat_number: string | null;
        email: string | null;
        phone: string | null;
        notes: string | null;
        archived_at: string | null;
    };
    worksAvailable: boolean;
};

function Item({ label, value }: { label: string; value: string | null }) {
    return (
        <div>
            <dt className="text-xs text-neutral-500">{label}</dt>
            <dd className="text-sm">{value || '—'}</dd>
        </div>
    );
}

export default function Show({ supplier, worksAvailable }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const url = `${gestionalePath}/fornitori/${supplier.id}`;
    return (
        <GestionaleLayout
            title={supplier.company_name}
            actions={
                <div className="flex gap-2">
                    <Link href={`${url}/modifica`} className="rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">
                        Modifica
                    </Link>
                    {supplier.archived_at ? (
                        <Button variant="secondary" type="button" onClick={() => router.post(`${url}/ripristina`, {}, { preserveScroll: true })}>
                            Ripristina
                        </Button>
                    ) : (
                        <Button variant="secondary" type="button" onClick={() => router.post(`${url}/archivia`, {}, { preserveScroll: true })}>
                            Archivia
                        </Button>
                    )}
                </div>
            }
        >
            <Head title={supplier.company_name} />
            {supplier.archived_at && (
                <p className="rounded-md border border-neutral-300 bg-neutral-100 px-4 py-2 text-sm">Fornitore archiviato il {formatDateTime(supplier.archived_at)}: non compare negli elenchi.</p>
            )}
            <Card title="Dati">
                <dl className="grid gap-4 sm:grid-cols-2">
                    <Item label="Indirizzo" value={supplier.address_line} />
                    <Item label="Partita IVA" value={supplier.vat_number} />
                    <Item label="Telefono" value={supplier.phone} />
                    <Item label="Email" value={supplier.email} />
                </dl>
            </Card>
            {supplier.notes && (
                <Card title="Note">
                    <p className="whitespace-pre-line text-sm">{supplier.notes}</p>
                </Card>
            )}
            <Card title="Storico lavorazioni">
                {worksAvailable ? null : (
                    <EmptyState>
                        Le lavorazioni arrivano con la Fase 5. Qui comparirà ogni lavoro affidato a questo fornitore, con veicolo, stato, data presunta di rilascio e
                        ritardi evidenziati.
                    </EmptyState>
                )}
            </Card>
        </GestionaleLayout>
    );
}
