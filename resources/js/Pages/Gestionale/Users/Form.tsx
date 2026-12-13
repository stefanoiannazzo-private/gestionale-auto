import { Head, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Card, Checkbox, Field, Select, StatusBadge } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../../types';

type Option = { value: string; label: string };
type Props = {
    user: null | { id: number; name: string; email: string; role: string; status: string; status_label: string; permissions: string[] };
    isSelf?: boolean;
    roles: Option[];
    grantable: Option[];
    operatorDefaults: string[];
};

export default function Form({ user, isSelf = false, roles, grantable, operatorDefaults }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/utenti`;
    const form = useForm({
        name: user?.name ?? '',
        email: user?.email ?? '',
        role: user?.role ?? 'operator',
        permissions: user?.permissions ?? ([] as string[]),
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        if (user) form.put(`${base}/${user.id}`, { preserveScroll: true });
        else form.post(base);
    }

    function togglePermission(value: string, on: boolean) {
        form.setData('permissions', on ? [...form.data.permissions, value] : form.data.permissions.filter((p) => p !== value));
    }

    const isOperator = form.data.role === 'operator';
    const title = user ? user.name : 'Invita utente';

    return (
        <GestionaleLayout title={title} actions={user && <StatusBadge status={user.status} label={user.status_label} />}>
            <Head title={title} />
            <form onSubmit={submit} className="space-y-6" noValidate>
                <Card title="Dati">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Nome e cognome" required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                        <Field
                            label="Email"
                            type="email"
                            required
                            value={form.data.email}
                            onChange={(e) => form.setData('email', e.target.value)}
                            error={form.errors.email}
                            hint={user ? 'Se la cambi, i link di accesso già emessi non saranno più validi.' : 'Riceverà il link per scegliere la password.'}
                        />
                    </div>
                </Card>

                <Card title="Ruolo e permessi">
                    {isSelf && <p className="mb-3 text-sm text-amber-800">Non puoi modificare il tuo ruolo o i tuoi permessi.</p>}
                    <Select label="Ruolo" options={roles} value={form.data.role} disabled={isSelf} onChange={(e) => form.setData('role', e.target.value)} error={form.errors.role} className="max-w-xs" />
                    {isOperator ? (
                        <div className="mt-4 space-y-3">
                            <p className="text-sm text-neutral-700">L'operatore può sempre: {operatorDefaults.join(', ').toLowerCase()}.</p>
                            <fieldset className="space-y-2">
                                <legend className="text-sm font-medium">Permessi aggiuntivi</legend>
                                {grantable.map((p) => (
                                    <Checkbox key={p.value} label={p.label} disabled={isSelf} checked={form.data.permissions.includes(p.value)} onChange={(on) => togglePermission(p.value, on)} />
                                ))}
                            </fieldset>
                            {form.errors.permissions && <p className="text-sm text-red-700">{form.errors.permissions}</p>}
                        </div>
                    ) : (
                        <p className="mt-4 text-sm text-neutral-700">L'amministratore ha tutti i permessi del rivenditore, inclusi utenti, impostazioni e dati economici.</p>
                    )}
                </Card>

                <Button type="submit" disabled={form.processing}>
                    {user ? 'Salva modifiche' : 'Invita utente'}
                </Button>
            </form>

            {user && !isSelf && (
                <Card title="Accesso">
                    <div className="flex flex-wrap gap-3">
                        {user.status !== 'disabled' && (
                            <Button type="button" variant="secondary" onClick={() => router.post(`${base}/${user.id}/link-accesso`, {}, { preserveScroll: true })}>
                                {user.status === 'invited' ? 'Invia nuovo link di attivazione' : 'Invia link per reimpostare la password'}
                            </Button>
                        )}
                        {user.status !== 'disabled' ? (
                            <Button type="button" variant="danger" onClick={() => router.post(`${base}/${user.id}/disattiva`, {}, { preserveScroll: true })}>
                                Disattiva utente
                            </Button>
                        ) : (
                            <Button type="button" variant="secondary" onClick={() => router.post(`${base}/${user.id}/riattiva`, {}, { preserveScroll: true })}>
                                Riattiva utente
                            </Button>
                        )}
                    </div>
                    <p className="mt-3 text-xs text-neutral-500">La disattivazione chiude subito le sessioni aperte. Lo storico resta: gli utenti non vengono eliminati.</p>
                </Card>
            )}
        </GestionaleLayout>
    );
}
