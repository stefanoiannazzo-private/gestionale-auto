import { Head, Link } from '@inertiajs/react';
import { Card, StatusBadge } from '../../../Components/ui';
import AdminLayout from '../../../Layouts/AdminLayout';
import type { Paginated } from '../../../types';

type TenantRow = {
    id: number;
    name: string;
    slug: string;
    status: string;
    status_label: string;
    primary_host: string | null;
    domains_count: number;
};

export default function Index({ tenants }: { tenants: Paginated<TenantRow> }) {
    return (
        <AdminLayout title="Tenant">
            <Head title="Tenant" />
            <Card
                title={`${tenants.total} tenant`}
                actions={
                    <Link href="/admin/tenants/create" className="rounded-md bg-brand-700 px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-800">
                        Nuovo tenant
                    </Link>
                }
            >
                {tenants.data.length === 0 ? (
                    <p className="text-sm text-neutral-600">Nessun tenant. Crea il primo rivenditore con «Nuovo tenant».</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="text-xs uppercase text-neutral-500">
                                <tr>
                                    <th scope="col" className="py-2 pr-4">
                                        Nome
                                    </th>
                                    <th scope="col" className="py-2 pr-4">
                                        Dominio principale
                                    </th>
                                    <th scope="col" className="py-2 pr-4">
                                        Domini
                                    </th>
                                    <th scope="col" className="py-2">
                                        Stato
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {tenants.data.map((t) => (
                                    <tr key={t.id}>
                                        <td className="py-2 pr-4">
                                            <Link href={`/admin/tenants/${t.id}`} className="font-medium text-brand-800 hover:underline">
                                                {t.name}
                                            </Link>
                                            <div className="text-xs text-neutral-500">{t.slug}</div>
                                        </td>
                                        <td className="py-2 pr-4 font-mono text-xs">{t.primary_host ?? '—'}</td>
                                        <td className="py-2 pr-4">{t.domains_count}</td>
                                        <td className="py-2">
                                            <StatusBadge status={t.status} label={t.status_label} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {tenants.last_page > 1 && (
                    <nav aria-label="Paginazione" className="mt-4 flex justify-between text-sm">
                        {tenants.prev_page_url ? <Link href={tenants.prev_page_url}>← Precedenti</Link> : <span />}
                        <span>
                            Pagina {tenants.current_page} di {tenants.last_page}
                        </span>
                        {tenants.next_page_url ? <Link href={tenants.next_page_url}>Successivi →</Link> : <span />}
                    </nav>
                )}
            </Card>
        </AdminLayout>
    );
}
