import { Head } from '@inertiajs/react';
import { Card, EmptyState, formatDateTime, Pagination } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { Paginated } from '../../../types';

type Row = { id: number; created_at: string | null; action: string; actor: string; subject: string | null; ip: string | null };

export default function Index({ logs }: { logs: Paginated<Row> }) {
    return (
        <GestionaleLayout title="Registro attività">
            <Head title="Registro attività" />
            <Card>
                {logs.data.length === 0 ? (
                    <EmptyState>Nessuna attività registrata.</EmptyState>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="text-xs uppercase text-neutral-500">
                                <tr>
                                    <th scope="col" className="py-2 pr-4">Quando</th>
                                    <th scope="col" className="py-2 pr-4">Evento</th>
                                    <th scope="col" className="py-2 pr-4">Chi</th>
                                    <th scope="col" className="py-2">Riguarda</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {logs.data.map((l) => (
                                    <tr key={l.id}>
                                        <td className="whitespace-nowrap py-2 pr-4">{formatDateTime(l.created_at)}</td>
                                        <td className="py-2 pr-4">{l.action}</td>
                                        <td className="py-2 pr-4">{l.actor}</td>
                                        <td className="py-2">{l.subject ?? '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination meta={logs} />
            </Card>
        </GestionaleLayout>
    );
}
