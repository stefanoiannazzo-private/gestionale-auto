import type { ButtonHTMLAttributes, InputHTMLAttributes, ReactNode, SelectHTMLAttributes } from 'react';
import { useId } from 'react';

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

export function Field({ label, error, hint, className, ...props }: FieldProps) {
    const id = useId();
    const describedBy = [error ? `${id}-error` : null, hint ? `${id}-hint` : null].filter(Boolean).join(' ') || undefined;
    return (
        <div className={className}>
            <label htmlFor={id} className="block text-sm font-medium text-neutral-800">
                {label}
            </label>
            <input
                id={id}
                {...props}
                aria-invalid={error ? true : undefined}
                aria-describedby={describedBy}
                className={cx(
                    'mt-1 block w-full rounded-md border bg-white px-3 py-2 text-sm shadow-sm',
                    error ? 'border-red-600' : 'border-neutral-300',
                )}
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
};

export function StatusBadge({ status, label }: { status: string; label: string }) {
    return (
        <span className={cx('inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold', statusStyles[status] ?? 'bg-neutral-100')}>
            {label}
        </span>
    );
}
