import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Button, StatusBadge, cx, formatDate, formatDateTime } from './ui';

export type Attempt = { id: number; version: number; action: string; outcome: string; message: string | null; created_at: string };
export type PublicationRow = {
    id: number;
    wants_published: boolean;
    state: string;
    state_label: string;
    in_sync: boolean;
    price_mode: 'base' | 'override';
    price_override: string;
    effective_price: string | null;
    first_published_at: string | null;
    published_at: string | null;
    last_synced_at: string | null;
    last_error: string | null;
    failures: number;
    withdrawn_reason: string | null;
    approved_by: string | null;
    approved_at: string | null;
    external_url: string | null;
    attempts: Attempt[];
};
export type ChannelRow = { key: string; name: string; status: 'configured' | 'not_configured' | 'simulator'; note: string; missing: string[]; publication: PublicationRow | null };

const actionLabel: Record<string, string> = { publish: 'Pubblicazione', update: 'Aggiornamento', unpublish: 'Ritiro', skip: 'Richiesta superata' };
const outcomeStyle: Record<string, string> = { success: 'text-green-800', failure: 'text-red-700', skipped: 'text-neutral-500' };

export function ChannelCard({ c, base, basePrice, canPublish, isOpen, ready }: { c: ChannelRow; base: string; basePrice: string | null; canPublish: boolean; isOpen: boolean; ready: boolean }) {
    const p = c.publication;
    const [editing, setEditing] = useState(false);
    const [askWithdraw, setAskWithdraw] = useState(false);
    const form = useForm({ channel: c.key, price_mode: p?.price_mode ?? 'base', price_override: p?.price_override ?? '' });
    const notConfigured = c.status === 'not_configured';
    const active = p?.wants_published ?? false;
    const blocked = !isOpen ? 'Il veicolo è venduto.' : !ready ? 'Segna la scheda come «pronta» per pubblicarla.' : c.missing.length ? `Mancano: ${c.missing.join(', ')}.` : null;

    function submit(e: FormEvent) {
        e.preventDefault();
        if (p && active) form.put(`${base}/canali/${p.id}`, { preserveScroll: true, onSuccess: () => setEditing(false) });
        else form.post(`${base}/canali`, { preserveScroll: true, onSuccess: () => setEditing(false) });
    }

    return (
        <div className={cx('rounded-lg border p-4', notConfigured ? 'border-dashed border-neutral-300 bg-neutral-50' : 'border-neutral-200 bg-white')}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p className="font-semibold">
                        {c.name}
                        {c.status === 'simulator' && <span className="ml-2 rounded bg-violet-100 px-1.5 py-0.5 text-[11px] font-medium text-violet-800">SIMULATORE</span>}
                    </p>
                    <p className="text-xs text-neutral-600">{c.note}</p>
                </div>
                {notConfigured ? (
                    <span className="rounded-full bg-neutral-200 px-2.5 py-0.5 text-xs font-semibold text-neutral-600">Non configurato</span>
                ) : p ? (
                    <StatusBadge status={`pub_${p.state}`} label={p.state === 'published' && !p.in_sync ? 'Aggiornamento in corso' : p.state_label} />
                ) : (
                    <span className="rounded-full bg-neutral-100 px-2.5 py-0.5 text-xs font-semibold text-neutral-600">Mai pubblicato</span>
                )}
            </div>

            {p && !notConfigured && (
                <dl className="mt-3 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                    <div className="flex justify-between gap-3">
                        <dt className="text-neutral-600">Prezzo sul canale</dt>
                        <dd className="font-medium">
                            {p.effective_price ?? '—'} <span className="text-xs font-normal text-neutral-500">{p.price_mode === 'base' ? '(prezzo base)' : '(specifico)'}</span>
                        </dd>
                    </div>
                    <div className="flex justify-between gap-3">
                        <dt className="text-neutral-600">Prima pubblicazione</dt>
                        <dd>{p.first_published_at ? formatDate(p.first_published_at) : '—'}</dd>
                    </div>
                    {p.approved_by && (
                        <div className="flex justify-between gap-3">
                            <dt className="text-neutral-600">Approvata da</dt>
                            <dd>
                                {p.approved_by} · {formatDateTime(p.approved_at)}
                            </dd>
                        </div>
                    )}
                    {!active && p.withdrawn_reason && (
                        <div className="flex justify-between gap-3">
                            <dt className="text-neutral-600">Motivo ritiro</dt>
                            <dd>{p.withdrawn_reason}</dd>
                        </div>
                    )}
                </dl>
            )}

            {p?.last_error && (
                <div className="mt-3 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900">
                    {p.last_error}
                    {canPublish && p.state === 'error' && (
                        <button type="button" className="ml-2 font-semibold underline" onClick={() => router.post(`${base}/canali/${p.id}/riprova`, {}, { preserveScroll: true })}>
                            Riprova ora
                        </button>
                    )}
                </div>
            )}

            {canPublish && !notConfigured && (
                <div className="mt-4">
                    {editing || (!active && !blocked) ? (
                        <form onSubmit={submit} className="flex flex-wrap items-end gap-3" noValidate>
                            <fieldset className="text-sm">
                                <legend className="mb-1 font-medium">Prezzo</legend>
                                <label className="mr-4 inline-flex items-center gap-1.5">
                                    <input type="radio" checked={form.data.price_mode === 'base'} onChange={() => form.setData('price_mode', 'base')} />
                                    Prezzo base {basePrice ? `(${basePrice})` : ''}
                                </label>
                                <label className="inline-flex items-center gap-1.5">
                                    <input type="radio" checked={form.data.price_mode === 'override'} onChange={() => form.setData('price_mode', 'override')} />
                                    Specifico per il canale
                                </label>
                            </fieldset>
                            {form.data.price_mode === 'override' && (
                                <div>
                                    <input
                                        aria-label="Prezzo specifico (€)"
                                        inputMode="decimal"
                                        value={form.data.price_override}
                                        onChange={(e) => form.setData('price_override', e.target.value)}
                                        placeholder="es. 8.700"
                                        className="w-32 rounded-md border border-neutral-300 px-2.5 py-1.5 text-sm"
                                    />
                                    {form.errors.price_override && <p className="mt-0.5 text-xs text-red-700">{form.errors.price_override}</p>}
                                </div>
                            )}
                            <Button type="submit" disabled={form.processing}>
                                {active ? 'Salva prezzo' : p ? 'Ripubblica' : 'Pubblica'}
                            </Button>
                            {editing && (
                                <Button type="button" variant="secondary" onClick={() => setEditing(false)}>
                                    Annulla
                                </Button>
                            )}
                        </form>
                    ) : active ? (
                        <div className="flex flex-wrap items-center gap-3 text-sm">
                            <Button type="button" variant="secondary" onClick={() => setEditing(true)}>
                                Cambia prezzo
                            </Button>
                            {askWithdraw ? (
                                <span className="flex items-center gap-3">
                                    <button type="button" className="font-semibold text-red-700" onClick={() => router.post(`${base}/canali/${p!.id}/ritira`, {}, { preserveScroll: true })}>
                                        Sì, ritira
                                    </button>
                                    <button type="button" onClick={() => setAskWithdraw(false)}>
                                        No
                                    </button>
                                </span>
                            ) : (
                                <button type="button" className="text-neutral-600 hover:text-red-700" onClick={() => setAskWithdraw(true)}>
                                    Ritira dal canale
                                </button>
                            )}
                        </div>
                    ) : (
                        <p className="text-sm text-amber-900">{blocked}</p>
                    )}
                </div>
            )}

            {p && p.attempts.length > 0 && (
                <details className="mt-3">
                    <summary className="cursor-pointer text-xs text-neutral-600">Diagnostica: ultimi tentativi</summary>
                    <ul className="mt-2 space-y-1 text-xs">
                        {p.attempts.map((a) => (
                            <li key={a.id} className="flex flex-wrap gap-x-2">
                                <span className="text-neutral-500">{formatDateTime(a.created_at)}</span>
                                <span>
                                    {actionLabel[a.action] ?? a.action} v{a.version}
                                </span>
                                <span className={outcomeStyle[a.outcome]}>{a.message}</span>
                            </li>
                        ))}
                    </ul>
                </details>
            )}
        </div>
    );
}
