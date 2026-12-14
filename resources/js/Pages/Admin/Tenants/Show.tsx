import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Card, Field, Select, StatusBadge } from '../../../Components/ui';
import AdminLayout from '../../../Layouts/AdminLayout';

type Props = {
    tenant: {
        id: number;
        name: string;
        slug: string;
        status: string;
        status_label: string;
        activated_at: string | null;
        suspended_at: string | null;
        suspension_reason: string | null;
    };
    domains: Array<{ id: number; host: string; type: string; type_label: string; is_primary: boolean; verified_at: string | null }>;
    admins: Array<{ id: number; name: string; email: string; status: string; status_label: string }>;
    audit: Array<{ id: number; action: string; actor_type: string; created_at: string | null }>;
    domainTypes: Array<{ value: string; label: string }>;
    gestionalePath: string;
};

const fmt = (iso: string | null) => (iso ? new Date(iso).toLocaleString('it-IT') : '—');

export default function Show({ tenant, domains, admins, audit, domainTypes, gestionalePath }: Props) {
    const base = `/admin/tenants/${tenant.id}`;
    const suspendForm = useForm({ reason: '' });
    const canSupport = tenant.status === 'active' && domains.some((d) => d.is_primary && d.verified_at);
    const domainForm = useForm({ host: '', type: 'custom' });

    function suspend(e: FormEvent) {
        e.preventDefault();
        suspendForm.post(`${base}/suspend`, { onSuccess: () => suspendForm.reset() });
    }

    function addDomain(e: FormEvent) {
        e.preventDefault();
        domainForm.post(`${base}/domains`, { onSuccess: () => domainForm.reset('host'), preserveScroll: true });
    }

    return (
        <AdminLayout title={tenant.name}>
            <Head title={tenant.name} />

            <div className="rounded-lg border-2 border-amber-400 bg-amber-50 p-5">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="max-w-2xl">
                        <h2 className="text-base font-bold text-amber-950">Modalità assistente</h2>
                        <p className="mt-1 text-sm text-amber-950/80">
                            Entri nel gestionale di {tenant.name} con tutti i permessi per aiutare il rivenditore. In alto vedrai una barra gialla con il pulsante per uscire. Ogni ingresso, uscita e
                            azione resta nel registro attività con il tuo nome. La sessione si chiude da sola dopo 4 ore.
                        </p>
                    </div>
                    <button
                        type="button"
                        disabled={!canSupport}
                        onClick={() => router.post(`${base}/assistenza`)}
                        className="rounded-md bg-amber-400 px-5 py-2.5 font-semibold text-amber-950 hover:bg-amber-300 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Entra come assistente
                    </button>
                </div>
                {!canSupport && <p className="mt-2 text-sm text-amber-950">Disponibile quando il rivenditore è attivo e ha un dominio principale verificato.</p>}
            </div>

            <Card title="Stato" actions={<StatusBadge status={tenant.status} label={tenant.status_label} />}>
                <dl className="grid gap-2 text-sm sm:grid-cols-3">
                    <div>
                        <dt className="text-neutral-500">Identificativo</dt>
                        <dd className="font-mono">{tenant.slug}</dd>
                    </div>
                    <div>
                        <dt className="text-neutral-500">Attivato il</dt>
                        <dd>{fmt(tenant.activated_at)}</dd>
                    </div>
                    <div>
                        <dt className="text-neutral-500">Sospeso il</dt>
                        <dd>{fmt(tenant.suspended_at)}</dd>
                    </div>
                </dl>
                {tenant.suspension_reason && <p className="mt-3 text-sm text-red-800">Motivo sospensione: {tenant.suspension_reason}</p>}

                <div className="mt-5 flex flex-wrap items-end gap-4">
                    {tenant.status !== 'active' && (
                        <Button type="button" onClick={() => router.post(`${base}/activate`, {}, { preserveScroll: true })}>
                            {tenant.status === 'suspended' ? 'Riattiva tenant' : 'Attiva tenant'}
                        </Button>
                    )}
                    {tenant.status !== 'suspended' && (
                        <form onSubmit={suspend} className="flex flex-wrap items-end gap-2">
                            <Field
                                label="Motivo della sospensione"
                                value={suspendForm.data.reason}
                                onChange={(e) => suspendForm.setData('reason', e.target.value)}
                                error={suspendForm.errors.reason}
                                className="w-72"
                            />
                            <Button type="submit" variant="danger" disabled={suspendForm.processing}>
                                Sospendi
                            </Button>
                        </form>
                    )}
                </div>
                <p className="mt-3 text-xs text-neutral-500">Sospensione: gli utenti vengono disconnessi, il gestionale rifiuta gli accessi e il sito mostra «temporaneamente non disponibile».</p>
            </Card>

            <Card title="Domini">
                <ul className="divide-y divide-neutral-200">
                    {domains.map((d) => (
                        <li key={d.id} className="flex flex-wrap items-center justify-between gap-3 py-2 text-sm">
                            <div>
                                <span className="font-mono">{d.host}</span>
                                <span className="ml-2 text-xs text-neutral-500">{d.type_label}</span>
                                {d.is_primary && <span className="ml-2 rounded bg-brand-50 px-1.5 py-0.5 text-xs text-brand-800">principale</span>}
                                <div className="text-xs text-neutral-500">
                                    {d.verified_at ? `Verificato il ${fmt(d.verified_at)}` : 'Non verificato: l’host non viene risolto'} · gestionale su{' '}
                                    <span className="font-mono">
                                        {d.host}
                                        {gestionalePath}
                                    </span>
                                </div>
                            </div>
                            <div className="flex gap-2">
                                {!d.verified_at && (
                                    <Button variant="secondary" type="button" onClick={() => router.post(`${base}/domains/${d.id}/verify`, {}, { preserveScroll: true })}>
                                        Segna verificato
                                    </Button>
                                )}
                                {d.verified_at && !d.is_primary && (
                                    <Button variant="secondary" type="button" onClick={() => router.post(`${base}/domains/${d.id}/primary`, {}, { preserveScroll: true })}>
                                        Rendi principale
                                    </Button>
                                )}
                                {!d.is_primary && (
                                    <Button variant="secondary" type="button" onClick={() => router.delete(`${base}/domains/${d.id}`, { preserveScroll: true })}>
                                        Rimuovi
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
                <form onSubmit={addDomain} className="mt-4 flex flex-wrap items-end gap-3">
                    <Field label="Nuovo host" value={domainForm.data.host} onChange={(e) => domainForm.setData('host', e.target.value.toLowerCase())} error={domainForm.errors.host} className="w-72" />
                    <Select label="Tipo" options={domainTypes} value={domainForm.data.type} onChange={(e) => domainForm.setData('type', e.target.value)} />
                    <Button type="submit" variant="secondary" disabled={domainForm.processing}>
                        Aggiungi dominio
                    </Button>
                </form>
                <p className="mt-3 text-xs text-neutral-500">Segna «verificato» un dominio personalizzato solo dopo aver controllato che il DNS punti alla piattaforma e che HTTPS sia attivo.</p>
            </Card>

            <Card title="Amministratori del tenant">
                <ul className="divide-y divide-neutral-200">
                    {admins.map((a) => (
                        <li key={a.id} className="flex flex-wrap items-center justify-between gap-3 py-2 text-sm">
                            <div>
                                {a.name} <span className="text-neutral-500">· {a.email}</span>
                            </div>
                            <div className="flex items-center gap-2">
                                <StatusBadge status={a.status} label={a.status_label} />
                                {a.status === 'invited' && (
                                    <Button variant="secondary" type="button" onClick={() => router.post(`${base}/admins/${a.id}/invitation`, {}, { preserveScroll: true })}>
                                        Nuovo link di attivazione
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
                <p className="mt-3 text-xs text-neutral-500">Il superadmin vede solo nome, email e stato degli amministratori. Non è previsto accesso ai dati operativi del tenant.</p>
            </Card>

            <Card title="Ultimi eventi">
                {audit.length === 0 ? (
                    <p className="text-sm text-neutral-600">Nessun evento.</p>
                ) : (
                    <ul className="space-y-1 text-sm">
                        {audit.map((a) => (
                            <li key={a.id}>
                                <span className="text-neutral-500">{fmt(a.created_at)}</span> · <span>{a.action}</span> · {a.actor_type}
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </AdminLayout>
    );
}
