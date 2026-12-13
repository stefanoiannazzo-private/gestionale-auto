import { Link } from '@inertiajs/react';
import { StatusBadge, cx, formatDate } from './ui';

export type CostAmounts = { kind: string; kind_label: string; vat_mode: string; vat_mode_label: string; vat_rate: string | null; net: string; vat: string; total: string };
export type WorkRow = {
    id: number;
    stock_entry_id: number;
    description: string;
    status: string;
    status_label: string;
    assigned_on: string | null;
    expected_release_on: string | null;
    completed_on: string | null;
    overdue: boolean;
    overdue_days: number | null;
    missing_release_date: boolean;
    cost: CostAmounts | null;
    supplier?: { id: number; name: string } | null;
    vehicle?: { id: number; title: string; plate: string | null } | null;
};

/**
 * Anteprima del calcolo IVA con la stessa convenzione del server (interi in centesimi,
 * arrotondamento half-up per voce). Il valore salvato è sempre quello calcolato dal server.
 */
export function parseEuro(value: string): number | null {
    const v = value.replace(/[\s€ ]/g, '');
    if (v === '') return null;
    let int: string;
    let dec = '0';
    if (v.includes(',')) {
        if (!/^\d{1,3}(\.\d{3})*,\d{1,2}$|^\d+,\d{1,2}$/.test(v)) return NaN;
        [int, dec] = v.replace(/\./g, '').split(',');
    } else if (/^\d{1,3}(\.\d{3})+$/.test(v)) {
        int = v.replace(/\./g, '');
    } else if (/^\d+(\.\d{1,2})?$/.test(v)) {
        [int, dec = '0'] = v.split('.');
    } else return NaN;
    return Number(int) * 100 + Number(dec.padEnd(2, '0'));
}

export const formatCents = (c: number) => `€ ${Math.trunc(c / 100).toLocaleString('it-IT')},${String(c % 100).padStart(2, '0')}`;

export function VatPreview({ amount, mode, rateBp }: { amount: string; mode: string; rateBp: string }) {
    const cents = parseEuro(amount);
    if (cents === null || Number.isNaN(cents)) return null;
    if (mode === 'no_vat') {
        return (
            <p className="text-sm text-neutral-700">
                Totale <strong>{formatCents(cents)}</strong>: l'importo coincide con il totale, nessuna IVA aggiunta.
            </p>
        );
    }
    const rate = Number(rateBp);
    const vat = Math.floor((cents * rate + 5000) / 10000);
    return (
        <p className="text-sm text-neutral-700">
            Imponibile {formatCents(cents)} + IVA {rate / 100}% {formatCents(vat)} = totale <strong>{formatCents(cents + vat)}</strong>
        </p>
    );
}

export function ReleaseDate({ w }: { w: WorkRow }) {
    if (w.status === 'completed') return <span>{w.completed_on ? `Completata il ${formatDate(w.completed_on)}` : 'Completata, data non indicata'}</span>;
    if (w.status === 'cancelled') return <span className="text-neutral-500">Annullata</span>;
    if (w.missing_release_date) return <span className="font-medium text-amber-800">Data di rilascio da indicare</span>;
    if (!w.expected_release_on) return <span className="text-neutral-500">Rilascio non indicato</span>;
    return (
        <span className={cx(w.overdue && 'font-semibold text-red-700')}>
            Rilascio previsto {formatDate(w.expected_release_on)}
            {w.overdue && ` · in ritardo di ${w.overdue_days === 1 ? '1 giorno' : `${w.overdue_days} giorni`}`}
        </span>
    );
}

export function WorkStatus({ w }: { w: WorkRow }) {
    return (
        <span className="flex flex-wrap gap-1">
            <StatusBadge status={w.status} label={w.status_label} />
            {w.overdue && <StatusBadge status="overdue" label="Scadenza superata" />}
        </span>
    );
}

export function CostCell({ cost }: { cost: CostAmounts | null }) {
    if (!cost) return <span className="text-neutral-500">Prezzo da definire</span>;
    return (
        <span className="sm:text-right">
            <span className="block font-semibold">{cost.total}</span>
            <span className="block text-xs text-neutral-600">
                {cost.vat_mode === 'plus_vat' ? `${cost.net} + IVA ${cost.vat_rate}` : 'senza IVA'}
                {cost.kind === 'estimate' && ' · stima'}
            </span>
        </span>
    );
}

export function WorkLink({ w, base, children }: { w: WorkRow; base: string; children: React.ReactNode }) {
    return (
        <Link href={`${base}/veicoli/${w.stock_entry_id}/lavorazioni/${w.id}/modifica`} className="font-medium text-brand-800 hover:underline">
            {children}
        </Link>
    );
}
