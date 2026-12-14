import { Link } from '@inertiajs/react';
import type React from 'react';
import type { ButtonHTMLAttributes, InputHTMLAttributes, ReactNode, SelectHTMLAttributes } from 'react';
import { useId, useState } from 'react';

export function cx(...classes: Array<string | false | null | undefined>): string {
    return classes.filter(Boolean).join(' ');
}

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & { variant?: 'primary' | 'secondary' | 'danger' };

export function Button({ variant = 'primary', className, ...props }: ButtonProps) {
    const styles = {
        primary: 'bg-brand-700 text-white hover:bg-brand-800',
        secondary: 'border border-neutral-300 bg-white text-neutral-800 hover:bg-neutral-100',
        danger: 'bg-red-700 text-white hover:bg-red-800',
    }[variant];
    return (
        <button
            {...props}
            className={cx(
                'inline-flex items-center justify-center rounded-md px-4 py-2 text-sm font-semibold transition disabled:cursor-not-allowed disabled:opacity-60',
                styles,
                className,
            )}
        />
    );
}

type FieldProps = InputHTMLAttributes<HTMLInputElement> & { label: string; error?: string; hint?: ReactNode };

export function Field({ label, error, hint, className, type, ...props }: FieldProps) {
    const id = useId();
    const [visible, setVisible] = useState(false);
    const isPassword = type === 'password';
    const describedBy = [error ? `${id}-error` : null, hint ? `${id}-hint` : null].filter(Boolean).join(' ') || undefined;
    return (
        <div className={className}>
            <label htmlFor={id} className="block text-sm font-medium text-neutral-800">
                {label}
            </label>
            <div className={cx('relative', 'mt-1')}>
                <input
                    id={id}
                    type={isPassword && visible ? 'text' : type}
                    {...props}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedBy}
                    className={cx(
                        'block w-full rounded-md border bg-white px-3 py-2 text-sm shadow-sm',
                        isPassword && 'pr-11',
                        error ? 'border-red-600' : 'border-neutral-300',
                    )}
                />
                {isPassword && (
                    <button
                        type="button"
                        onClick={() => setVisible((v) => !v)}
                        aria-label={visible ? 'Nascondi password' : 'Mostra password'}
                        aria-pressed={visible}
                        aria-controls={id}
                        title={visible ? 'Nascondi password' : 'Mostra password'}
                        className="absolute inset-y-0 right-0 flex w-10 items-center justify-center rounded-r-md text-neutral-500 hover:text-neutral-800 focus-visible:outline-2 focus-visible:outline-brand-700"
                    >
                        <EyeIcon off={visible} />
                    </button>
                )}
            </div>
            {hint && (
                <p id={`${id}-hint`} className="mt-1 text-xs text-neutral-500">
                    {hint}
                </p>
            )}
            {error && (
                <p id={`${id}-error`} className="mt-1 text-sm text-red-700">
                    {error}
                </p>
            )}
        </div>
    );
}

function EyeIcon({ off }: { off: boolean }) {
    return (
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
            <circle cx="12" cy="12" r="3" />
            {off && <path d="M3 3l18 18" />}
        </svg>
    );
}

type SelectProps = SelectHTMLAttributes<HTMLSelectElement> & {
    label: string;
    error?: string;
    options: Array<{ value: string; label: string }>;
};

export function Select({ label, error, options, className, ...props }: SelectProps) {
    const id = useId();
    return (
        <div className={className}>
            <label htmlFor={id} className="block text-sm font-medium text-neutral-800">
                {label}
            </label>
            <select
                id={id}
                {...props}
                aria-invalid={error ? true : undefined}
                className="mt-1 block w-full rounded-md border border-neutral-300 bg-white px-3 py-2 text-sm shadow-sm"
            >
                {options.map((o) => (
                    <option key={o.value} value={o.value}>
                        {o.label}
                    </option>
                ))}
            </select>
            {error && <p className="mt-1 text-sm text-red-700">{error}</p>}
        </div>
    );
}

export function Card({ title, children, actions }: { title?: string; children: ReactNode; actions?: ReactNode }) {
    return (
        <section className="rounded-lg border border-neutral-200 bg-white shadow-sm">
            {(title || actions) && (
                <header className="flex items-center justify-between gap-4 border-b border-neutral-200 px-5 py-3">
                    {title && <h2 className="text-base font-semibold">{title}</h2>}
                    {actions}
                </header>
            )}
            <div className="p-5">{children}</div>
        </section>
    );
}

const statusStyles: Record<string, string> = {
    active: 'bg-green-100 text-green-800',
    pending: 'bg-amber-100 text-amber-800',
    invited: 'bg-amber-100 text-amber-800',
    suspended: 'bg-red-100 text-red-800',
    disabled: 'bg-neutral-200 text-neutral-700',
    for_sale: 'bg-green-100 text-green-800',
    negotiating: 'bg-amber-100 text-amber-800',
    sold: 'bg-neutral-200 text-neutral-700',
    draft: 'bg-neutral-100 text-neutral-700 ring-1 ring-inset ring-neutral-300',
    ready: 'bg-sky-100 text-sky-800',
    archived: 'bg-neutral-200 text-neutral-600',
    to_start: 'bg-neutral-100 text-neutral-700 ring-1 ring-inset ring-neutral-300',
    in_progress: 'bg-sky-100 text-sky-800',
    completed: 'bg-green-100 text-green-800',
    cancelled: 'bg-neutral-200 text-neutral-500 line-through',
    overdue: 'bg-red-100 text-red-800',
    estimate: 'bg-amber-100 text-amber-800',
    confirmed: 'bg-green-100 text-green-800',
    queued: 'bg-neutral-100 text-neutral-700',
    processing: 'bg-sky-100 text-sky-800',
    needs_review: 'bg-amber-100 text-amber-800',
    failed: 'bg-red-100 text-red-800',
    discarded: 'bg-neutral-200 text-neutral-500',
    pub_pending_publish: 'bg-sky-100 text-sky-800',
    pub_published: 'bg-green-100 text-green-800',
    pub_pending_removal: 'bg-amber-100 text-amber-800',
    pub_removed: 'bg-neutral-100 text-neutral-700',
    pub_error: 'bg-red-100 text-red-800',
    actual: 'bg-neutral-100 text-neutral-700',
};

export function StatusBadge({ status, label }: { status: string; label: string }) {
    return (
        <span className={cx('inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold', statusStyles[status] ?? 'bg-neutral-100')}>
            {label}
        </span>
    );
}

type TextareaProps = React.TextareaHTMLAttributes<HTMLTextAreaElement> & { label: string; error?: string; hint?: ReactNode };

export function Textarea({ label, error, hint, className, ...props }: TextareaProps) {
    const id = useId();
    return (
        <div className={className}>
            <label htmlFor={id} className="block text-sm font-medium text-neutral-800">
                {label}
            </label>
            <textarea
                id={id}
                {...props}
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? `${id}-error` : hint ? `${id}-hint` : undefined}
                className={cx('mt-1 block w-full rounded-md border bg-white px-3 py-2 text-sm shadow-sm', error ? 'border-red-600' : 'border-neutral-300')}
            />
            {hint && (
                <p id={`${id}-hint`} className="mt-1 text-xs text-neutral-500">
                    {hint}
                </p>
            )}
            {error && (
                <p id={`${id}-error`} className="mt-1 text-sm text-red-700">
                    {error}
                </p>
            )}
        </div>
    );
}

export function Checkbox({ label, hint, checked, onChange, disabled }: { label: string; hint?: string; checked: boolean; onChange: (v: boolean) => void; disabled?: boolean }) {
    const id = useId();
    return (
        <div className="flex items-start gap-2">
            <input id={id} type="checkbox" className="mt-1" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} />
            <label htmlFor={id} className={cx('text-sm', disabled && 'text-neutral-400')}>
                {label}
                {hint && <span className="block text-xs text-neutral-500">{hint}</span>}
            </label>
        </div>
    );
}

export function EmptyState({ children }: { children: ReactNode }) {
    return <p className="rounded-md border border-dashed border-neutral-300 px-4 py-8 text-center text-sm text-neutral-600">{children}</p>;
}

export function Pagination({ meta }: { meta: { current_page: number; last_page: number; total: number; prev_page_url: string | null; next_page_url: string | null } }) {
    if (meta.last_page <= 1) return null;
    return (
        <nav aria-label="Paginazione" className="mt-4 flex items-center justify-between text-sm">
            {meta.prev_page_url ? (
                <Link href={meta.prev_page_url} preserveScroll className="rounded border border-neutral-300 px-3 py-1 hover:bg-neutral-100">
                    ← Precedenti
                </Link>
            ) : (
                <span />
            )}
            <span className="text-neutral-600">
                Pagina {meta.current_page} di {meta.last_page} · {meta.total} risultati
            </span>
            {meta.next_page_url ? (
                <Link href={meta.next_page_url} preserveScroll className="rounded border border-neutral-300 px-3 py-1 hover:bg-neutral-100">
                    Successivi →
                </Link>
            ) : (
                <span />
            )}
        </nav>
    );
}

export const formatDate = (iso: string | null | undefined) => (iso ? new Date(iso).toLocaleDateString('it-IT') : '—');

export const formatNumber = (n: number | null | undefined) => (n === null || n === undefined ? '—' : n.toLocaleString('it-IT'));

export const formatDateTime = (iso: string | null | undefined) => (iso ? new Date(iso).toLocaleString('it-IT', { dateStyle: 'short', timeStyle: 'short' }) : '—');
