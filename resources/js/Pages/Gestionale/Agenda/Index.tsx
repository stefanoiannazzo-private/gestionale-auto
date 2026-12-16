import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Fragment, useEffect, useState } from 'react';
import AgendaCalendar, { type CalendarData } from '../../../Components/AgendaCalendar';
import SearchPicker from '../../../Components/SearchPicker';
import SidePanel from '../../../Components/SidePanel';
import { Button, Card, Checkbox, EmptyState, Field, Pagination, Select, StatusBadge, Textarea, cx, formatDateTime } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { Paginated, SharedProps } from '../../../types';

type Row = {
    id: number;
    date: string;
    day_label: string;
    start: string;
    end: string;
    past: boolean;
    name: string;
    email: string | null;
    phone: string | null;
    notes: string | null;
    vehicle_id: number | null;
    vehicle_title: string | null;
    source: 'site' | 'manual';
    status: 'requested' | 'confirmed' | 'declined' | 'cancelled';
    status_label: string;
    notification: string | null;
    customer_mail: string | null;
    customer_mail_failed: boolean;
    decision_message: string | null;
    decided_by: string | null;
    decided_at: string | null;
    created_at: string | null;
};

type Rule = { weekday: number; start_time: string; end_time: string };
type Closure = { id: number; starts_on: string; ends_on: string; note: string | null };
type Availability = {
    appointments_enabled: boolean;
    appointment_slot_minutes: number;
    appointment_min_notice_hours: number;
    appointment_days_ahead: number;
    slot_options: number[];
    rules: Rule[];
    closures: Closure[];
    preview: Array<{ date: string; label: string; times: string[] }>;
    free_total: number;
};

type View = 'calendario' | 'da-confermare' | 'in-programma' | 'archivio' | 'disponibilita';

type Props = {
    view: View;
    appointments: Paginated<Row> | null;
    counts: { toConfirm: number; upcoming: number };
    today: string;
    availability: Availability | null;
    calendar: (Omit<CalendarData, 'events'> & { events: Row[] }) | null;
    canEditAvailability: boolean;
    bookingOpen: boolean;
    vehicles: Array<{ value: string; label: string }>;
    slotMinutes: number;
};

const WEEKDAYS = ['Lunedì', 'Martedì', 'Mercoledì', 'Giovedì', 'Venerdì', 'Sabato', 'Domenica'];

const STATUS_STYLE: Record<Row['status'], string> = {
    requested: 'pending',
    confirmed: 'confirmed',
    declined: 'disabled',
    cancelled: 'cancelled',
};

const dateIt = (iso: string) => new Date(`${iso}T12:00:00`).toLocaleDateString('it-IT', { weekday: 'short', day: 'numeric', month: 'short' });

export default function Index(props: Props) {
    const { view, appointments, counts, bookingOpen } = props;
    const { gestionalePath } = usePage<SharedProps>().props;
    const base = `${gestionalePath}/agenda`;
    const [creating, setCreating] = useState<{ date: string; start: string } | null>(null);
    const [declining, setDeclining] = useState<Row | null>(null);
    const [opened, setOpened] = useState<number | null>(null);
    const openedRow = props.calendar?.events.find((e) => e.id === opened) ?? null;

    const tabs: Array<{ value: View; label: string; count?: number }> = [
        { value: 'calendario', label: 'Calendario' },
        { value: 'da-confermare', label: 'Da confermare', count: counts.toConfirm },
        { value: 'in-programma', label: 'Elenco', count: counts.upcoming },
        { value: 'archivio', label: 'Archivio' },
        { value: 'disponibilita', label: 'Disponibilità' },
    ];

    return (
        <GestionaleLayout title="Agenda">
            <Head title="Agenda" />
            <div className="space-y-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <p className="max-w-2xl text-sm text-neutral-600">
                        I clienti chiedono un appuntamento dalla scheda del veicolo sul sito. L&apos;orario resta riservato finché non lo confermi o lo rifiuti: in entrambi i
                        casi il cliente riceve un&apos;email.
                        {!bookingOpen && (
                            <>
                                {' '}
                                <strong className="text-amber-800">Il sito oggi non propone appuntamenti:</strong> imposta le fasce orarie in «Disponibilità».
                            </>
                        )}
                    </p>
                    <Button onClick={() => setCreating({ date: props.today, start: '10:00' })}>+ Nuovo appuntamento</Button>
                </div>

                <div role="tablist" aria-label="Viste dell'agenda" className="flex flex-wrap gap-1">
                    {tabs.map((t) => (
                        <button
                            key={t.value}
                            role="tab"
                            aria-selected={view === t.value}
                            onClick={() => router.get(base, { vista: t.value }, { preserveState: false, replace: true })}
                            className={cx(
                                'inline-flex items-center gap-2 rounded-md px-3 py-1.5 text-sm font-medium',
                                view === t.value ? 'bg-brand-700 text-white' : 'bg-white text-neutral-700 ring-1 ring-neutral-300 hover:bg-neutral-50',
                            )}
                        >
                            {t.label}
                            {t.count !== undefined && t.count > 0 && (
                                <span
                                    className={cx(
                                        'rounded-full px-1.5 text-xs font-bold',
                                        view === t.value ? 'bg-white/25' : t.value === 'da-confermare' ? 'bg-amber-200 text-amber-900' : 'bg-neutral-200',
                                    )}
                                >
                                    {t.count}
                                </span>
                            )}
                        </button>
                    ))}
                </div>

                {view === 'calendario' && props.calendar && (
                    <AgendaCalendar
                        data={props.calendar}
                        base={base}
                        today={props.today}
                        slotMinutes={props.slotMinutes}
                        onCreate={(date, start) => setCreating({ date, start })}
                        onOpen={(id) => setOpened(id)}
                    />
                )}
                {view === 'disponibilita' && props.availability && <AvailabilityEditor availability={props.availability} canEdit={props.canEditAvailability} base={base} />}
                {appointments && <AppointmentList view={view} appointments={appointments} base={base} onDecline={setDeclining} />}
            </div>
            <NewAppointment preset={creating} onClose={() => setCreating(null)} base={base} vehicles={props.vehicles} slotMinutes={props.slotMinutes} />
            <EventPanel
                row={openedRow}
                base={base}
                onClose={() => setOpened(null)}
                onDecline={(r) => {
                    setOpened(null);
                    setDeclining(r);
                }}
            />
            <DeclinePanel row={declining} onClose={() => setDeclining(null)} base={base} />
        </GestionaleLayout>
    );
}

function AppointmentList({ view, appointments, base, onDecline: setDeclining }: { view: View; appointments: Paginated<Row>; base: string; onDecline: (r: Row) => void }) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const [busy, setBusy] = useState<number | null>(null);

    const post = (r: Row, action: string) =>
        router.post(`${base}/${r.id}/${action}`, {}, { preserveScroll: true, onStart: () => setBusy(r.id), onFinish: () => setBusy(null) });

    if (appointments.data.length === 0) {
        return (
            <Card>
                <EmptyState>
                    {view === 'da-confermare' ? 'Nessuna richiesta da confermare.' : view === 'in-programma' ? 'Nessun appuntamento in programma.' : 'Archivio vuoto.'}
                </EmptyState>
            </Card>
        );
    }

    let lastDay = '';
    return (
        <Card>
            <ul className="divide-y divide-neutral-100">
                {appointments.data.map((r) => {
                    const showDay = r.date !== lastDay;
                    lastDay = r.date;
                    return (
                        <Fragment key={r.id}>
                            {showDay && (
                                <li className="bg-neutral-50 px-3 py-2 text-xs font-semibold uppercase tracking-wide text-neutral-600 first:rounded-t-md">{r.day_label}</li>
                            )}
                            <li className={cx('flex flex-wrap items-start gap-x-5 gap-y-3 py-4', r.status === 'requested' && 'border-l-4 border-amber-500 pl-3')}>
                                <div className="w-24 shrink-0">
                                    <p className="text-lg font-bold tabular-nums">{r.start}</p>
                                    <p className="text-xs text-neutral-500 tabular-nums">fino alle {r.end}</p>
                                </div>
                                <div className="min-w-0 flex-1 space-y-1">
                                    <p className="font-semibold">
                                        {r.name}
                                        <span className="ml-2 align-middle">
                                            <StatusBadge status={STATUS_STYLE[r.status]} label={r.status_label} />
                                        </span>
                                        {r.source === 'manual' && <span className="ml-2 align-middle text-xs font-normal text-neutral-500">inserito a mano</span>}
                                    </p>
                                    <p className="text-sm">
                                        {r.vehicle_id ? (
                                            <Link href={`${gestionalePath}/veicoli/${r.vehicle_id}`} className="font-medium text-brand-800 hover:underline">
                                                🚗 {r.vehicle_title}
                                            </Link>
                                        ) : (
                                            <span className="text-neutral-600">{r.vehicle_title ?? 'Nessun veicolo collegato'}</span>
                                        )}
                                    </p>
                                    <p className="text-sm text-neutral-700">
                                        {r.email && (
                                            <a href={`mailto:${r.email}`} className="text-brand-800 underline">
                                                {r.email}
                                            </a>
                                        )}
                                        {r.email && r.phone && ' · '}
                                        {r.phone && (
                                            <a href={`tel:${r.phone.replace(/[^0-9+]/g, '')}`} className="text-brand-800 underline">
                                                {r.phone}
                                            </a>
                                        )}
                                    </p>
                                    {r.notes && <p className="max-w-prose whitespace-pre-line text-sm text-neutral-800">«{r.notes}»</p>}
                                    {r.decision_message && <p className="max-w-prose text-sm text-neutral-600">Messaggio al cliente: {r.decision_message}</p>}
                                    <p className="text-xs text-neutral-500">
                                        {r.source === 'site' && <>Richiesto dal sito il {formatDateTime(r.created_at)}</>}
                                        {r.decided_by && r.status !== 'requested' && (
                                            <>
                                                {r.source === 'site' ? ' · ' : ''}
                                                {r.status_label} da {r.decided_by} il {formatDateTime(r.decided_at)}
                                            </>
                                        )}
                                        {r.notification && <span className="font-medium text-amber-800"> · {r.notification}</span>}
                                        {r.customer_mail && <span className={cx(r.customer_mail_failed && 'font-medium text-red-700')}> · {r.customer_mail}</span>}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {r.status === 'requested' && (
                                        <>
                                            <Button onClick={() => post(r, 'conferma')} disabled={busy === r.id}>
                                                Conferma
                                            </Button>
                                            <Button variant="secondary" onClick={() => setDeclining(r)} disabled={busy === r.id}>
                                                Rifiuta
                                            </Button>
                                        </>
                                    )}
                                    {r.status === 'confirmed' && !r.past && (
                                        <Button variant="secondary" onClick={() => setDeclining(r)} disabled={busy === r.id}>
                                            Annulla appuntamento
                                        </Button>
                                    )}
                                    {r.customer_mail_failed && (
                                        <Button variant="secondary" onClick={() => post(r, 'reinvia-email')} disabled={busy === r.id}>
                                            Reinvia email
                                        </Button>
                                    )}
                                </div>
                            </li>
                        </Fragment>
                    );
                })}
            </ul>
            <Pagination meta={appointments} />
        </Card>
    );
}

function EventPanel({ row, base, onClose, onDecline }: { row: Row | null; base: string; onClose: () => void; onDecline: (r: Row) => void }) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const [busy, setBusy] = useState(false);
    const requested = row?.status === 'requested';
    return (
        <SidePanel
            open={row !== null}
            title={requested ? 'Richiesta da confermare' : 'Appuntamento'}
            submitLabel={requested ? 'Conferma e avvisa il cliente' : row && !row.past ? 'Annulla appuntamento' : 'Chiudi'}
            processing={busy}
            onClose={onClose}
            onSubmit={() => {
                if (!row) return;
                if (requested)
                    router.post(`${base}/${row.id}/conferma`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: onClose });
                else if (!row.past) onDecline(row);
                else onClose();
            }}
        >
            {row && (
                <div className="space-y-4">
                    <div>
                        <p className="text-sm text-neutral-600">{row.day_label}</p>
                        <p className="text-2xl font-bold tabular-nums">
                            {row.start}–{row.end}
                        </p>
                        <p className="mt-1">
                            <StatusBadge status={STATUS_STYLE[row.status]} label={row.status_label} />
                            {row.source === 'manual' && <span className="ml-2 text-xs text-neutral-500">inserito a mano</span>}
                        </p>
                    </div>
                    <dl className="grid gap-3 text-sm sm:grid-cols-[8rem_1fr]">
                        <dt className="text-neutral-500">Cliente</dt>
                        <dd className="font-semibold">{row.name}</dd>
                        <dt className="text-neutral-500">Veicolo</dt>
                        <dd>
                            {row.vehicle_id ? (
                                <Link href={`${gestionalePath}/veicoli/${row.vehicle_id}`} className="font-medium text-brand-800 hover:underline">
                                    🚗 {row.vehicle_title}
                                </Link>
                            ) : (
                                (row.vehicle_title ?? '—')
                            )}
                        </dd>
                        <dt className="text-neutral-500">Contatti</dt>
                        <dd>
                            {row.email && (
                                <a href={`mailto:${row.email}`} className="block text-brand-800 underline">
                                    {row.email}
                                </a>
                            )}
                            {row.phone && (
                                <a href={`tel:${row.phone.replace(/[^0-9+]/g, '')}`} className="block text-brand-800 underline">
                                    {row.phone}
                                </a>
                            )}
                            {!row.email && !row.phone && '—'}
                        </dd>
                        {row.notes && (
                            <>
                                <dt className="text-neutral-500">Note</dt>
                                <dd className="whitespace-pre-line">{row.notes}</dd>
                            </>
                        )}
                    </dl>
                    <p className="text-xs text-neutral-500">
                        {row.source === 'site' && <>Richiesto dal sito il {formatDateTime(row.created_at)}. </>}
                        {row.decided_by && row.status !== 'requested' && (
                            <>
                                {row.status_label} da {row.decided_by} il {formatDateTime(row.decided_at)}.{' '}
                            </>
                        )}
                        {row.customer_mail}
                    </p>
                    {requested && (
                        <Button type="button" variant="secondary" onClick={() => onDecline(row)}>
                            Rifiuta la richiesta
                        </Button>
                    )}
                    {row.customer_mail_failed && (
                        <Button type="button" variant="secondary" onClick={() => router.post(`${base}/${row.id}/reinvia-email`, {}, { preserveScroll: true })}>
                            Reinvia email
                        </Button>
                    )}
                </div>
            )}
        </SidePanel>
    );
}

function DeclinePanel({ row, onClose, base }: { row: Row | null; onClose: () => void; base: string }) {
    const form = useForm({ message: '' });
    const isRequest = row?.status === 'requested';
    return (
        <SidePanel
            open={row !== null}
            title={isRequest ? 'Rifiuta la richiesta' : 'Annulla l\u2019appuntamento'}
            submitLabel={isRequest ? 'Rifiuta e avvisa il cliente' : 'Annulla e avvisa il cliente'}
            processing={form.processing}
            onClose={() => {
                form.reset();
                onClose();
            }}
            onSubmit={() =>
                row &&
                form.post(`${base}/${row.id}/rifiuta`, {
                    preserveScroll: true,
                    onSuccess: () => {
                        form.reset();
                        onClose();
                    },
                })
            }
        >
            {row && (
                <>
                    <p className="text-sm text-neutral-700">
                        <strong>{row.name}</strong>, {row.day_label.toLowerCase()} alle {row.start}
                        {row.vehicle_title ? ` · ${row.vehicle_title}` : ''}. L&apos;orario torna libero sul sito.
                    </p>
                    {row.email ? (
                        <p className="text-sm text-neutral-700">Il cliente riceve un&apos;email a {row.email}. Puoi aggiungere un messaggio, per esempio un orario alternativo.</p>
                    ) : (
                        <p className="text-sm text-amber-800">Il cliente non ha lasciato un&apos;email: avvisalo per telefono.</p>
                    )}
                    <Textarea
                        label="Messaggio al cliente (facoltativo)"
                        rows={4}
                        value={form.data.message}
                        onChange={(e) => form.setData('message', e.target.value)}
                        error={form.errors.message}
                        placeholder="Es. quel giorno siamo chiusi, possiamo vederci venerdì alle 10?"
                    />
                </>
            )}
        </SidePanel>
    );
}

function NewAppointment({
    preset,
    onClose,
    base,
    vehicles,
    slotMinutes,
}: {
    preset: { date: string; start: string } | null;
    onClose: () => void;
    base: string;
    vehicles: Props['vehicles'];
    slotMinutes: number;
}) {
    const open = preset !== null;
    const addMinutes = (hm: string, m: number) => {
        const [h, mm] = hm.split(':').map(Number);
        const t = Math.min(h * 60 + mm + m, 23 * 60 + 59);
        return `${String(Math.floor(t / 60)).padStart(2, '0')}:${String(t % 60).padStart(2, '0')}`;
    };
    const form = useForm({ date: '', start_time: '10:00', end_time: addMinutes('10:00', slotMinutes), name: '', email: '', phone: '', notes: '', vehicle_id: '', send_mail: true });
    useEffect(() => {
        if (preset) {
            form.clearErrors();
            form.setData((d) => ({ ...d, date: preset.date, start_time: preset.start, end_time: addMinutes(preset.start, slotMinutes) }));
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [preset]);
    return (
        <SidePanel
            open={open}
            title="Nuovo appuntamento"
            submitLabel="Salva appuntamento"
            processing={form.processing}
            onClose={() => {
                form.reset();
                onClose();
            }}
            onSubmit={() => {
                form.transform((d) => ({ ...d, vehicle_id: d.vehicle_id || null }));
                form.post(base, {
                    preserveScroll: true,
                    onSuccess: () => {
                        form.reset();
                        onClose();
                    },
                });
            }}
        >
            <p className="text-sm text-neutral-600">Per un appuntamento preso al telefono o in sede. È già confermato e occupa l&apos;orario anche sul sito.</p>
            <div className="grid gap-4 sm:grid-cols-3">
                <Field label="Giorno" type="date" value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} error={form.errors.date} />
                <Field
                    label="Dalle"
                    type="time"
                    value={form.data.start_time}
                    onChange={(e) => form.setData((d) => ({ ...d, start_time: e.target.value, end_time: addMinutes(e.target.value, slotMinutes) }))}
                    error={form.errors.start_time}
                />
                <Field label="Alle" type="time" value={form.data.end_time} onChange={(e) => form.setData('end_time', e.target.value)} error={form.errors.end_time} />
            </div>
            <SearchPicker
                id="appointment-vehicle"
                label="Veicolo (facoltativo)"
                value={form.data.vehicle_id}
                options={vehicles}
                onChange={(v) => form.setData('vehicle_id', v)}
                placeholder="Cerca per marca, modello o targa"
                error={form.errors.vehicle_id}
            />
            <Field label="Nome e cognome del cliente" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} />
                <Field label="Telefono" type="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} error={form.errors.phone} />
            </div>
            <Textarea label="Note" rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} error={form.errors.notes} />
            <Checkbox
                label="Invia al cliente l'email di conferma"
                hint="Solo se hai inserito la sua email."
                checked={form.data.send_mail}
                onChange={(v) => form.setData('send_mail', v)}
            />
        </SidePanel>
    );
}

function AvailabilityEditor({ availability, canEdit, base }: { availability: Availability; canEdit: boolean; base: string }) {
    const form = useForm({
        appointments_enabled: availability.appointments_enabled,
        appointment_slot_minutes: availability.appointment_slot_minutes,
        appointment_min_notice_hours: availability.appointment_min_notice_hours,
        appointment_days_ahead: availability.appointment_days_ahead,
        rules: availability.rules,
    });
    const closure = useForm({ starts_on: '', ends_on: '', note: '' });
    const errors = form.errors as Record<string, string>;

    const setRule = (i: number, patch: Partial<Rule>) => form.setData('rules', form.data.rules.map((r, j) => (j === i ? { ...r, ...patch } : r)));
    const addRule = (weekday: number) => {
        const last = form.data.rules.filter((r) => r.weekday === weekday).at(-1);
        const rule = last ? { weekday, start_time: last.end_time < '14:30' ? '14:30' : last.end_time, end_time: '18:30' } : { weekday, start_time: '09:00', end_time: '12:30' };
        form.setData('rules', [...form.data.rules, rule]);
    };
    const copyMonday = () => {
        const monday = form.data.rules.filter((r) => r.weekday === 1);
        if (monday.length === 0) return;
        const others = form.data.rules.filter((r) => r.weekday === 1 || r.weekday > 5);
        const copies = [2, 3, 4, 5].flatMap((d) => monday.map((r) => ({ ...r, weekday: d })));
        form.setData('rules', [...others, ...copies]);
    };

    return (
        <div className="grid gap-4 xl:grid-cols-[1fr_360px]">
            <div className="space-y-4">
                <Card
                    title="Orari in cui ricevi i clienti"
                    actions={
                        canEdit && (
                            <Button variant="secondary" onClick={copyMonday} type="button">
                                Copia il lunedì da martedì a venerdì
                            </Button>
                        )
                    }
                >
                    <fieldset disabled={!canEdit} className="space-y-1">
                        {WEEKDAYS.map((label, idx) => {
                            const weekday = idx + 1;
                            const rows = form.data.rules.map((r, i) => ({ r, i })).filter(({ r }) => r.weekday === weekday);
                            return (
                                <div key={weekday} className="flex flex-wrap items-start gap-3 border-b border-neutral-100 py-3 last:border-0">
                                    <p className="w-28 pt-2 text-sm font-semibold">{label}</p>
                                    <div className="min-w-0 flex-1 space-y-2">
                                        {rows.length === 0 && <p className="pt-2 text-sm text-neutral-500">Chiuso</p>}
                                        {rows.map(({ r, i }) => (
                                            <div key={i} className="flex flex-wrap items-center gap-2">
                                                <input
                                                    type="time"
                                                    aria-label={`${label}, dalle`}
                                                    value={r.start_time}
                                                    onChange={(e) => setRule(i, { start_time: e.target.value })}
                                                    className={cx('rounded-md border px-2 py-1.5 text-sm', errors[`rules.${i}.start_time`] ? 'border-red-600' : 'border-neutral-300')}
                                                />
                                                <span className="text-sm text-neutral-500">–</span>
                                                <input
                                                    type="time"
                                                    aria-label={`${label}, alle`}
                                                    value={r.end_time}
                                                    onChange={(e) => setRule(i, { end_time: e.target.value })}
                                                    className={cx('rounded-md border px-2 py-1.5 text-sm', errors[`rules.${i}.end_time`] ? 'border-red-600' : 'border-neutral-300')}
                                                />
                                                {canEdit && (
                                                    <button
                                                        type="button"
                                                        onClick={() => form.setData('rules', form.data.rules.filter((_, j) => j !== i))}
                                                        className="rounded px-2 py-1 text-sm text-neutral-500 hover:bg-neutral-100 hover:text-red-700"
                                                        aria-label={`Togli la fascia di ${label} ${r.start_time}–${r.end_time}`}
                                                    >
                                                        Togli
                                                    </button>
                                                )}
                                                {(errors[`rules.${i}.start_time`] || errors[`rules.${i}.end_time`]) && (
                                                    <span className="text-sm text-red-700">{errors[`rules.${i}.start_time`] ?? errors[`rules.${i}.end_time`]}</span>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                    {canEdit && (
                                        <button type="button" onClick={() => addRule(weekday)} className="pt-2 text-sm font-medium text-brand-800 hover:underline">
                                            + Aggiungi fascia
                                        </button>
                                    )}
                                </div>
                            );
                        })}
                    </fieldset>
                </Card>

                <Card title="Regole delle prenotazioni dal sito">
                    <fieldset disabled={!canEdit} className="space-y-4">
                        <Checkbox
                            label="Il sito propone gli appuntamenti"
                            hint="Togli la spunta per sospendere le prenotazioni online senza cancellare gli orari."
                            checked={form.data.appointments_enabled}
                            onChange={(v) => form.setData('appointments_enabled', v)}
                        />
                        <div className="grid gap-4 sm:grid-cols-3">
                            <Select
                                label="Durata di un appuntamento"
                                value={String(form.data.appointment_slot_minutes)}
                                onChange={(e) => form.setData('appointment_slot_minutes', Number(e.target.value))}
                                options={availability.slot_options.map((m) => ({ value: String(m), label: m < 60 ? `${m} minuti` : m === 60 ? '1 ora' : `${m / 60} ore`.replace('.5', ' e mezza') }))}
                                error={form.errors.appointment_slot_minutes}
                            />
                            <Field
                                label="Preavviso minimo (ore)"
                                type="number"
                                min={0}
                                value={form.data.appointment_min_notice_hours}
                                onChange={(e) => form.setData('appointment_min_notice_hours', Number(e.target.value))}
                                error={form.errors.appointment_min_notice_hours}
                                hint="Es. 12: stasera non si prenota domattina presto."
                            />
                            <Field
                                label="Prenotabile fino a (giorni)"
                                type="number"
                                min={1}
                                value={form.data.appointment_days_ahead}
                                onChange={(e) => form.setData('appointment_days_ahead', Number(e.target.value))}
                                error={form.errors.appointment_days_ahead}
                            />
                        </div>
                    </fieldset>
                </Card>
                {canEdit ? (
                    <div className="flex justify-end">
                        <Button onClick={() => form.put(`${base}/disponibilita`, { preserveScroll: true })} disabled={form.processing}>
                            {form.processing ? 'Salvataggio…' : 'Salva disponibilità'}
                        </Button>
                    </div>
                ) : (
                    <p className="text-sm text-neutral-600">Solo un amministratore può cambiare le disponibilità.</p>
                )}
            </div>

            <div className="space-y-4">
                <Card title="Giorni di chiusura">
                    <p className="mb-3 text-sm text-neutral-600">Ferie, festivi, fiere: in questi giorni il sito non propone orari.</p>
                    {availability.closures.length === 0 ? (
                        <p className="text-sm text-neutral-500">Nessuna chiusura in programma.</p>
                    ) : (
                        <ul className="mb-3 divide-y divide-neutral-100 text-sm">
                            {availability.closures.map((c) => (
                                <li key={c.id} className="flex items-center justify-between gap-2 py-2">
                                    <span>
                                        <strong>{c.starts_on === c.ends_on ? dateIt(c.starts_on) : `${dateIt(c.starts_on)} – ${dateIt(c.ends_on)}`}</strong>
                                        {c.note && <span className="text-neutral-600"> · {c.note}</span>}
                                    </span>
                                    {canEdit && (
                                        <button
                                            type="button"
                                            onClick={() => router.delete(`${base}/chiusure/${c.id}`, { preserveScroll: true })}
                                            className="rounded px-2 py-1 text-neutral-500 hover:bg-neutral-100 hover:text-red-700"
                                        >
                                            Togli
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {canEdit && (
                        <form
                            className="mt-3 space-y-3 border-t border-neutral-100 pt-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                closure.post(`${base}/chiusure`, { preserveScroll: true, onSuccess: () => closure.reset() });
                            }}
                        >
                            <div className="grid grid-cols-2 gap-3">
                                <Field label="Dal" type="date" value={closure.data.starts_on} onChange={(e) => closure.setData('starts_on', e.target.value)} error={closure.errors.starts_on} />
                                <Field label="Al (facoltativo)" type="date" value={closure.data.ends_on} onChange={(e) => closure.setData('ends_on', e.target.value)} error={closure.errors.ends_on} />
                            </div>
                            <Field label="Motivo (facoltativo)" value={closure.data.note} onChange={(e) => closure.setData('note', e.target.value)} placeholder="Es. ferie di Natale" />
                            <Button type="submit" variant="secondary" disabled={closure.processing}>
                                Aggiungi chiusura
                            </Button>
                        </form>
                    )}
                </Card>

                <Card title="Come lo vede il cliente">
                    {availability.preview.length === 0 ? (
                        <p className="text-sm text-amber-800">Oggi il sito non propone nessun orario.</p>
                    ) : (
                        <>
                            <p className="mb-3 text-sm text-neutral-600">{availability.free_total} orari liberi nel periodo prenotabile. I primi giorni:</p>
                            <ul className="space-y-2 text-sm">
                                {availability.preview.map((d) => (
                                    <li key={d.date}>
                                        <p className="font-semibold">{d.label}</p>
                                        <p className="text-neutral-600">{d.times.join(' · ')}</p>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </Card>
            </div>
        </div>
    );
}
