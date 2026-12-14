import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { cx } from './ui';
import type { SharedProps } from '../types';

export const euro = (cents: number | null | undefined, decimals = 0) =>
    cents === null || cents === undefined
        ? '—'
        : `${cents < 0 ? "−\u00a0" : ""}€\u00a0${(Math.abs(cents) / 100).toLocaleString('it-IT', { minimumFractionDigits: decimals, maximumFractionDigits: decimals, useGrouping: 'always' } as unknown as Intl.NumberFormatOptions)}`;
export const euroAxis = (cents: number) => {
    const v = cents / 100;
    return v >= 1000 ? `${(v / 1000).toLocaleString('it-IT', { maximumFractionDigits: 1 })}k` : v.toLocaleString('it-IT', { maximumFractionDigits: 0 });
};
export const pct = (v: number | null | undefined) => (v === null || v === undefined ? '—' : `${v.toLocaleString('it-IT', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`);

export function ReportTabs({ active }: { active: 'statistiche' | 'bilancio' }) {
    const { gestionalePath } = usePage<SharedProps>().props;
    return (
        <nav aria-label="Sezioni" className="flex gap-1 border-b border-neutral-200">
            {(
                [
                    ['statistiche', 'Statistiche'],
                    ['bilancio', 'Bilancio'],
                ] as const
            ).map(([k, l]) => (
                <Link
                    key={k}
                    href={`${gestionalePath}/${k}`}
                    aria-current={active === k ? 'page' : undefined}
                    className={cx('-mb-px border-b-2 px-3 py-2 text-sm', active === k ? 'border-brand-700 font-semibold text-brand-800' : 'border-transparent text-neutral-600 hover:text-neutral-900')}
                >
                    {l}
                </Link>
            ))}
        </nav>
    );
}

export function Kpi({ label, value, note, tone }: { label: string; value: ReactNode; note?: ReactNode; tone?: 'pos' | 'neg' }) {
    return (
        <div className="rounded-lg border border-neutral-200 bg-white px-4 py-3 shadow-sm">
            <p className="text-xs text-neutral-600">{label}</p>
            <p className={cx('mt-1 text-2xl font-bold', tone === 'pos' && 'text-green-700', tone === 'neg' && 'text-red-700')}>{value}</p>
            {note && <p className="mt-0.5 text-xs text-neutral-500">{note}</p>}
        </div>
    );
}

export const PERIODS = [
    { value: '12mesi', label: 'Ultimi 12 mesi' },
    { value: 'anno', label: 'Anno in corso' },
    { value: 'anno_scorso', label: 'Anno scorso' },
    { value: 'mese', label: 'Mese in corso' },
    { value: 'personalizzato', label: 'Date personalizzate' },
];
