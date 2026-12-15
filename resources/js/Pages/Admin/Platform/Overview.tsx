import { Head, Link } from '@inertiajs/react';
import { Card, StatusBadge } from '../../../Components/ui';
import AdminLayout from '../../../Layouts/AdminLayout';
import { enterAsSupport } from './support';

type Row = {
    id: number;
    name: string;
    status: string;
    in_stock: number;
    customers: number;
    users: number;
    sold_month: number;
    revenue_month: string;
    last_activity: string | null;
};

const STATUS: Record<string, string> = { active: 'Attivo', pending: 'In attesa', suspended: 'Sospeso' };

export default function Overview({ rows, totals }: { rows: Row[]; totals: { tenants: number; in_stock: number; customers: number; sold_month: number; revenue_month: string } }) {
    const kpis = [
        { label: 'Rivenditori', value: totals.tenants },
        { label: 'Veicoli in vendita', value: totals.in_stock },
        { label: 'Clienti', value: totals.customers },
        { label: 'Venduti questo mese', value: totals.sold_month },
        { label: 'Incassato questo mese', value: totals.revenue_month },
    ];
    return (
        <AdminLayout title="Panoramica della piattaforma" description="I numeri di tutti i rivenditori in un colpo d’occhio. Clicca un numero per aprire l’elenco filtrato.">
            <Head title="Panoramica" />
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                {kpis.map((k) => (
                    <div key={k.label} className="rounded-xl border border-neutral-200 bg-white p-4 shadow-sm">
                        <p className="text-sm text-neutral-600">{k.label}</p>
                        <p className="mt-1 text-3xl font-bold tabular-nums">{k.value}</p>
                    </div>
                ))}
            </div>
            <Card title="Rivenditori">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[56rem] text-sm">
                        <thead>
                            <tr className="border-b border-neutral-200 text-left text-neutral-600">
                                <th className="py-2 pr-3 font-medium">Rivenditore</th>
                                <th className="py-2 pr-3 text-right font-medium">In vendita</th>
                                <th className="py-2 pr-3 text-right font-medium">Clienti</th>
                                <th className="py-2 pr-3 text-right font-medium">Utenti</th>
                                <th className="py-2 pr-3 text-right font-medium">Venduti nel mese</th>
                                <th className="py-2 pr-3 text-right font-medium">Incassato nel mese</th>
                                <th className="py-2 pr-3 font-medium">Ultima attività</th>
                                <th className="py-2" />
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-neutral-100">
                            {rows.map((r) => (
                                <tr key={r.id}>
                                    <td className="py-2.5 pr-3">
                                        <Link href={`/admin/tenants/${r.id}`} className="font-semibold text-brand-800 hover:underline">
                                            {r.name}
                                        </Link>{' '}
                                        <StatusBadge status={r.status} label={STATUS[r.status] ?? r.status} />
                                    </td>
                                    <td className="py-2.5 pr-3 text-right tabular-nums">
                                        <Link href={`/admin/veicoli?rivenditore=${r.id}`} className="hover:underline">
                                            {r.in_stock}
                                        </Link>
                                    </td>
                                    <td className="py-2.5 pr-3 text-right tabular-nums">
                                        <Link href={`/admin/clienti?rivenditore=${r.id}`} className="hover:underline">
                                            {r.customers}
                                        </Link>
                                    </td>
                                    <td className="py-2.5 pr-3 text-right tabular-nums">{r.users}</td>
                                    <td className="py-2.5 pr-3 text-right tabular-nums">
                                        <Link href={`/admin/pratiche?rivenditore=${r.id}&stato=confirmed`} className="hover:underline">
                                            {r.sold_month}
                                        </Link>
                                    </td>
                                    <td className="py-2.5 pr-3 text-right whitespace-nowrap tabular-nums">{r.revenue_month}</td>
                                    <td className="py-2.5 pr-3 whitespace-nowrap text-neutral-600">{r.last_activity ? new Date(r.last_activity.replace(' ', 'T')).toLocaleString('it-IT') : '—'}</td>
                                    <td className="py-2.5 text-right">
                                        {r.status === 'active' && (
                                            <button
                                                type="button"
                                                onClick={() => enterAsSupport(r.id)}
                                                className="rounded-md bg-amber-400 px-3 py-1.5 text-xs font-semibold whitespace-nowrap text-amber-950 hover:bg-amber-300"
                                            >
                                                Entra come assistente
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Card>
        </AdminLayout>
    );
}
