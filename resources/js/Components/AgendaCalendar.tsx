import { router } from '@inertiajs/react';
import { useEffect, useMemo } from 'react';
import { cx } from './ui';

export type CalendarEvent = {
    id: number;
    date: string;
    start: string;
    end: string;
    name: string;
    vehicle_title: string | null;
    status: 'requested' | 'confirmed' | 'declined' | 'cancelled';
    status_label: string;
};

export type CalendarData = {
    mode: 'giorno' | 'settimana' | 'mese';
    anchor: string;
    month: string;
    from: string;
    to: string;
    title: string;
    prev: string;
    next: string;
    events: CalendarEvent[];
    rules: Array<{ weekday: number; start_time: string; end_time: string }>;
    closures: Array<{ starts_on: string; ends_on: string; note: string | null }>;
    min_hour: number;
    max_hour: number;
};

const PX_PER_MIN = 1.2;
const WEEKDAYS_SHORT = ['Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab', 'Dom'];
const MODES: Array<{ value: CalendarData['mode']; label: string }> = [
    { value: 'giorno', label: 'Giorno' },
    { value: 'settimana', label: 'Settimana' },
    { value: 'mese', label: 'Mese' },
];

const toMin = (hm: string) => Number(hm.slice(0, 2)) * 60 + Number(hm.slice(3, 5));
const toHm = (m: number) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;

/** Date locali senza fuso: «2026-12-18» → oggetto Date a mezzogiorno, per evitare salti di giorno. */
const parseDay = (iso: string) => new Date(`${iso}T12:00:00`);
const isoDay = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const addDays = (iso: string, n: number) => {
    const d = parseDay(iso);
    d.setDate(d.getDate() + n);
    return isoDay(d);
};
const weekdayIso = (iso: string) => ((parseDay(iso).getDay() + 6) % 7) + 1;

function rangeDays(from: string, to: string): string[] {
    const out: string[] = [];
    for (let d = from; d <= to; d = addDays(d, 1)) out.push(d);
    return out;
}

/** Colonne affiancate per appuntamenti che si sovrappongono nello stesso giorno. */
function lanes(events: CalendarEvent[]): Map<number, { lane: number; of: number }> {
    const sorted = [...events].sort((a, b) => a.start.localeCompare(b.start));
    const result = new Map<number, { lane: number; of: number }>();
    let group: CalendarEvent[] = [];
    let groupEnd = '';
    const flush = () => {
        const ends: string[] = [];
        const assigned: Array<[number, number]> = [];
        for (const e of group) {
            let lane = ends.findIndex((end) => end <= e.start);
            if (lane === -1) {
                lane = ends.length;
                ends.push(e.end);
            } else ends[lane] = e.end;
            assigned.push([e.id, lane]);
        }
        for (const [id, lane] of assigned) result.set(id, { lane, of: ends.length });
        group = [];
    };
    for (const e of sorted) {
        if (group.length && e.start >= groupEnd) flush();
        group.push(e);
        groupEnd = group.length === 1 || e.end > groupEnd ? e.end : groupEnd;
    }
    if (group.length) flush();
    return result;
}

const EVENT_STYLE: Record<string, string> = {
    requested: 'border-amber-500 bg-amber-50 text-amber-950 hover:bg-amber-100',
    confirmed: 'border-green-600 bg-green-50 text-green-950 hover:bg-green-100',
};

export default function AgendaCalendar({
    data,
    base,
    today,
    slotMinutes,
    onCreate,
    onOpen,
}: {
    data: CalendarData;
    base: string;
    today: string;
    slotMinutes: number;
    onCreate: (date: string, start: string) => void;
    onOpen: (id: number) => void;
}) {
    const go = (params: { modo?: string; data?: string }) =>
        router.get(base, { vista: 'calendario', modo: params.modo ?? data.mode, data: params.data ?? data.anchor }, { preserveScroll: true, preserveState: true, replace: true });

    // Sul telefono la settimana non ci sta: se non è stata scelta una vista si parte dal giorno.
    useEffect(() => {
        const params = new URLSearchParams(window.location.search);
        if (!params.get('modo') && window.matchMedia('(max-width: 639px)').matches && data.mode === 'settimana') go({ modo: 'giorno' });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const closedNote = (day: string): string | null | undefined => {
        const c = data.closures.find((x) => x.starts_on <= day && x.ends_on >= day);
        return c ? (c.note ?? 'Chiuso') : undefined;
    };
    const rulesFor = (day: string) => data.rules.filter((r) => r.weekday === weekdayIso(day));
    const firstFree = (day: string) => rulesFor(day)[0]?.start_time ?? '10:00';

    return (
        <section className="rounded-lg border border-neutral-200 bg-white shadow-sm" aria-label="Calendario degli appuntamenti">
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-neutral-200 px-4 py-3">
                <div className="flex items-center gap-2">
                    <button type="button" onClick={() => go({ data: data.prev })} className="rounded-md px-2.5 py-1.5 text-lg leading-none ring-1 ring-neutral-300 hover:bg-neutral-50" aria-label="Periodo precedente">
                        ‹
                    </button>
                    <button type="button" onClick={() => go({ data: today })} className="rounded-md px-3 py-1.5 text-sm font-medium ring-1 ring-neutral-300 hover:bg-neutral-50">
                        Oggi
                    </button>
                    <button type="button" onClick={() => go({ data: data.next })} className="rounded-md px-2.5 py-1.5 text-lg leading-none ring-1 ring-neutral-300 hover:bg-neutral-50" aria-label="Periodo successivo">
                        ›
                    </button>
                    <h2 className="ml-2 text-base font-semibold sm:text-lg">{data.title}</h2>
                </div>
                <div role="group" aria-label="Vista" className="inline-flex rounded-md p-0.5 ring-1 ring-neutral-300">
                    {MODES.map((m) => (
                        <button
                            key={m.value}
                            type="button"
                            aria-pressed={data.mode === m.value}
                            onClick={() => go({ modo: m.value })}
                            className={cx('rounded px-3 py-1 text-sm font-medium', data.mode === m.value ? 'bg-brand-700 text-white' : 'text-neutral-700 hover:bg-neutral-100')}
                        >
                            {m.label}
                        </button>
                    ))}
                </div>
            </header>

            {data.mode === 'mese' ? (
                <MonthGrid data={data} today={today} closedNote={closedNote} rulesFor={rulesFor} onDay={(d) => go({ modo: 'giorno', data: d })} onCreate={(d) => onCreate(d, firstFree(d))} onOpen={onOpen} />
            ) : (
                <TimeGrid
                    days={data.mode === 'giorno' ? [data.anchor] : rangeDays(data.from, data.to)}
                    data={data}
                    today={today}
                    slotMinutes={slotMinutes}
                    closedNote={closedNote}
                    rulesFor={rulesFor}
                    onCreate={onCreate}
                    onOpen={onOpen}
                    onDay={(d) => go({ modo: 'giorno', data: d })}
                />
            )}

            <footer className="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-neutral-200 px-4 py-2 text-xs text-neutral-600">
                <span className="inline-flex items-center gap-1.5">
                    <span className="h-3 w-5 rounded-sm border-l-4 border-amber-500 bg-amber-50" /> Da confermare
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <span className="h-3 w-5 rounded-sm border-l-4 border-green-600 bg-green-50" /> Confermato
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <span className="h-3 w-3 rounded-sm bg-white ring-1 ring-neutral-300" /> Orario di apertura
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <span className="h-3 w-3 rounded-sm bg-neutral-100 ring-1 ring-neutral-200" /> Fuori orario o chiuso
                </span>
                <span>Clic su uno spazio vuoto per aggiungere un appuntamento.</span>
            </footer>
        </section>
    );
}

function TimeGrid({
    days,
    data,
    today,
    slotMinutes,
    closedNote,
    rulesFor,
    onCreate,
    onOpen,
    onDay,
}: {
    days: string[];
    data: CalendarData;
    today: string;
    slotMinutes: number;
    closedNote: (d: string) => string | null | undefined;
    rulesFor: (d: string) => CalendarData['rules'];
    onCreate: (date: string, start: string) => void;
    onOpen: (id: number) => void;
    onDay: (d: string) => void;
}) {
    const step = 60 % slotMinutes === 0 && slotMinutes <= 60 ? slotMinutes : 30;
    const startMin = data.min_hour * 60;
    const endMin = data.max_hour * 60;
    const rows = useMemo(() => {
        const r: number[] = [];
        for (let m = startMin; m < endMin; m += step) r.push(m);
        return r;
    }, [startMin, endMin, step]);
    const hours = rows.filter((m) => m % 60 === 0);
    const height = (endMin - startMin) * PX_PER_MIN;
    const nowMin = (() => {
        const n = new Date();
        return n.getHours() * 60 + n.getMinutes();
    })();
    const single = days.length === 1;

    return (
        <div className="overflow-x-auto">
            <div className={cx('grid', !single && 'min-w-[760px]')} style={{ gridTemplateColumns: `3.5rem repeat(${days.length}, minmax(0, 1fr))` }}>
                <div className="sticky left-0 z-10 border-b border-neutral-200 bg-white" />
                {days.map((d) => {
                    const note = closedNote(d);
                    const dt = parseDay(d);
                    return (
                        <div key={d} className={cx('border-b border-l border-neutral-200 px-2 py-2 text-center', d === today && 'bg-brand-50')}>
                            <button type="button" onClick={() => onDay(d)} className="w-full rounded hover:bg-neutral-100" disabled={single}>
                                <span className="block text-xs uppercase tracking-wide text-neutral-500">{WEEKDAYS_SHORT[(dt.getDay() + 6) % 7]}</span>
                                <span className={cx('block text-lg font-semibold', d === today && 'text-brand-800')}>
                                    {single ? dt.toLocaleDateString('it-IT', { day: 'numeric', month: 'long' }) : dt.getDate()}
                                </span>
                            </button>
                            {note !== undefined && <span className="mt-0.5 block truncate text-xs font-medium text-neutral-500">{note}</span>}
                        </div>
                    );
                })}

                <div className="sticky left-0 z-10 bg-white" style={{ height }}>
                    {hours.map((m) => (
                        <div key={m} className="absolute right-2 -translate-y-2 text-xs tabular-nums text-neutral-500" style={{ top: (m - startMin) * PX_PER_MIN }}>
                            {toHm(m)}
                        </div>
                    ))}
                </div>
                {days.map((d) => {
                    const closed = closedNote(d) !== undefined;
                    const rules = rulesFor(d);
                    const events = data.events.filter((e) => e.date === d);
                    const layout = lanes(events);
                    return (
                        <div key={d} className="relative border-l border-neutral-200" style={{ height }}>
                            {rows.map((m) => {
                                const hm = toHm(m);
                                const open = !closed && rules.some((r) => r.start_time <= hm && toHm(m + step) <= r.end_time);
                                const past = d < today || (d === today && m + step <= nowMin);
                                return (
                                    <button
                                        key={m}
                                        type="button"
                                        onClick={() => onCreate(d, hm)}
                                        aria-label={`Nuovo appuntamento ${parseDay(d).toLocaleDateString('it-IT', { weekday: 'long', day: 'numeric', month: 'long' })} alle ${hm}`}
                                        className={cx(
                                            'group absolute inset-x-0 border-t text-left',
                                            m % 60 === 0 ? 'border-neutral-200' : 'border-dashed border-neutral-100',
                                            open ? 'bg-white hover:bg-brand-50' : 'bg-neutral-100/80 hover:bg-neutral-200/70',
                                            past && 'opacity-60',
                                        )}
                                        style={{ top: (m - startMin) * PX_PER_MIN, height: step * PX_PER_MIN }}
                                    >
                                        <span className="hidden px-1.5 text-xs font-semibold text-brand-800 group-hover:inline group-focus-visible:inline">+ {hm}</span>
                                    </button>
                                );
                            })}
                            {d === today && nowMin >= startMin && nowMin <= endMin && (
                                <div className="pointer-events-none absolute inset-x-0 z-10 border-t-2 border-brand-600" style={{ top: (nowMin - startMin) * PX_PER_MIN }} aria-hidden="true" />
                            )}
                            {events.map((e) => {
                                const pos = layout.get(e.id) ?? { lane: 0, of: 1 };
                                const top = (Math.max(toMin(e.start), startMin) - startMin) * PX_PER_MIN;
                                const h = Math.max((Math.min(toMin(e.end), endMin) - Math.max(toMin(e.start), startMin)) * PX_PER_MIN, 22);
                                return (
                                    <button
                                        key={e.id}
                                        type="button"
                                        onClick={() => onOpen(e.id)}
                                        className={cx('absolute z-20 overflow-hidden rounded-md border-l-4 px-1.5 py-0.5 text-left text-xs shadow-sm ring-1 ring-black/5', EVENT_STYLE[e.status])}
                                        style={{ top: top + 1, height: h - 2, left: `calc(${(pos.lane / pos.of) * 100}% + 2px)`, width: `calc(${100 / pos.of}% - 4px)` }}
                                        title={`${e.start}–${e.end} ${e.name}${e.vehicle_title ? ` · ${e.vehicle_title}` : ''} (${e.status_label})`}
                                    >
                                        <span className="font-semibold tabular-nums">{e.start}</span> <span className="font-semibold">{e.name}</span>
                                        {h > 36 && e.vehicle_title && <span className="block truncate opacity-80">🚗 {e.vehicle_title}</span>}
                                        {h > 52 && <span className="block truncate opacity-70">{e.status_label}</span>}
                                    </button>
                                );
                            })}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

function MonthGrid({
    data,
    today,
    closedNote,
    rulesFor,
    onDay,
    onCreate,
    onOpen,
}: {
    data: CalendarData;
    today: string;
    closedNote: (d: string) => string | null | undefined;
    rulesFor: (d: string) => CalendarData['rules'];
    onDay: (d: string) => void;
    onCreate: (d: string) => void;
    onOpen: (id: number) => void;
}) {
    const days = rangeDays(data.from, data.to);
    return (
        <div className="overflow-x-auto">
            <div className="grid min-w-[640px] grid-cols-7">
                {WEEKDAYS_SHORT.map((w) => (
                    <div key={w} className="border-b border-neutral-200 px-2 py-2 text-center text-xs font-semibold uppercase tracking-wide text-neutral-500">
                        {w}
                    </div>
                ))}
                {days.map((d, i) => {
                    const inMonth = d.startsWith(data.month);
                    const note = closedNote(d);
                    const open = note === undefined && rulesFor(d).length > 0;
                    const events = data.events.filter((e) => e.date === d);
                    const shown = events.slice(0, 3);
                    return (
                        <div
                            key={d}
                            className={cx('relative min-h-[112px] border-b border-neutral-200 p-1.5', i % 7 !== 0 && 'border-l', open && inMonth ? 'bg-white' : 'bg-neutral-50', !inMonth && 'opacity-50')}
                        >
                            <button type="button" onClick={() => onCreate(d)} className="absolute inset-0 hover:bg-brand-50/60" aria-label={`Nuovo appuntamento il ${parseDay(d).toLocaleDateString('it-IT', { day: 'numeric', month: 'long' })}`} />
                            <div className="pointer-events-none relative flex items-center justify-between">
                                <button
                                    type="button"
                                    onClick={() => onDay(d)}
                                    className={cx('pointer-events-auto rounded-full px-2 py-0.5 text-sm font-semibold hover:bg-neutral-200', d === today && 'bg-brand-700 text-white hover:bg-brand-800')}
                                    title="Apri il giorno"
                                >
                                    {parseDay(d).getDate()}
                                </button>
                                {note !== undefined && <span className="truncate text-[11px] text-neutral-500">{note}</span>}
                            </div>
                            <ul className="pointer-events-none relative mt-1 space-y-1">
                                {shown.map((e) => (
                                    <li key={e.id}>
                                        <button
                                            type="button"
                                            onClick={() => onOpen(e.id)}
                                            className={cx('pointer-events-auto block w-full truncate rounded border-l-4 px-1.5 py-0.5 text-left text-xs', EVENT_STYLE[e.status])}
                                            title={`${e.start} ${e.name}${e.vehicle_title ? ` · ${e.vehicle_title}` : ''}`}
                                        >
                                            <span className="font-semibold tabular-nums">{e.start}</span> {e.name}
                                        </button>
                                    </li>
                                ))}
                                {events.length > shown.length && (
                                    <li>
                                        <button type="button" onClick={() => onDay(d)} className="pointer-events-auto px-1.5 text-xs font-medium text-brand-800 hover:underline">
                                            +{events.length - shown.length} altri
                                        </button>
                                    </li>
                                )}
                            </ul>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
