import { useEffect, useId, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { cx } from './ui';

export type PickerOption = { value: string; label: string };

const MAX_SHOWN = 50;

/** Minuscole, senza accenti: «Nicolò» si trova anche scrivendo «nicolo». */
export function normalize(s: string): string {
    return s.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
}

/** Tutte le parole scritte devono comparire nell'etichetta (targhe anche senza spazi). */
function matches(label: string, words: string[]): boolean {
    const l = normalize(label);
    const compact = l.replace(/\s+/g, '');
    return words.every((w) => l.includes(w) || compact.includes(w));
}

/**
 * Campo di ricerca con menu a tendina: si scrive l'inizio del nome, l'elenco si
 * filtra mentre si scrive e, se manca, si può creare al volo (onCreate).
 */
export default function SearchPicker({
    id,
    label,
    value,
    options,
    onChange,
    placeholder,
    error,
    createLabel,
    onCreate,
}: {
    id: string;
    label: string;
    value: string;
    options: PickerOption[];
    onChange: (value: string) => void;
    placeholder: string;
    error?: string;
    /** Testo della voce di creazione, es. «Crea nuovo cliente». */
    createLabel?: string;
    onCreate?: (text: string) => void;
}) {
    const listId = useId();
    const inputRef = useRef<HTMLInputElement>(null);
    const boxRef = useRef<HTMLDivElement>(null);
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState(false);
    const [active, setActive] = useState(0);
    const selected = options.find((o) => o.value === value);

    const text = query.trim();
    const words = normalize(text).split(/\s+/).filter(Boolean);
    const found = useMemo(() => (words.length ? options.filter((o) => matches(o.label, words)) : options), [options, words.join(' ')]);
    const shown = found.slice(0, words.length ? MAX_SHOWN : 8);
    const canCreate = Boolean(onCreate && createLabel && text);
    const count = shown.length + (canCreate ? 1 : 0);

    useEffect(() => setActive(0), [text]);

    // Chiude il menu quando si clicca fuori.
    useEffect(() => {
        if (!open) return;
        const close = (e: MouseEvent) => {
            if (boxRef.current && !boxRef.current.contains(e.target as Node)) {
                setOpen(false);
                setEditing(false);
                setQuery('');
            }
        };
        document.addEventListener('mousedown', close);
        return () => document.removeEventListener('mousedown', close);
    }, [open]);

    function pick(v: string) {
        onChange(v);
        setQuery('');
        setOpen(false);
        setEditing(false);
    }

    function create() {
        if (!onCreate || !text) return;
        setOpen(false);
        setEditing(false);
        onCreate(text);
        setQuery('');
    }

    function choose(i: number) {
        if (i < shown.length) pick(shown[i].value);
        else if (canCreate) create();
    }

    function onKey(e: KeyboardEvent<HTMLInputElement>) {
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setOpen(true);
            setActive((a) => Math.min(a + 1, Math.max(count - 1, 0)));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setActive((a) => Math.max(a - 1, 0));
        } else if (e.key === 'Enter') {
            // Invio sceglie la voce evidenziata e non invia il modulo della pratica.
            e.preventDefault();
            if (open && count > 0) choose(active);
        } else if (e.key === 'Escape') {
            setOpen(false);
            setEditing(false);
            setQuery('');
        }
    }

    function startEditing() {
        setEditing(true);
        setOpen(true);
        setTimeout(() => inputRef.current?.focus(), 0);
    }

    const showInput = !selected || editing;

    return (
        <div ref={boxRef} className="relative">
            <label htmlFor={id} className="block text-sm font-medium text-neutral-800">
                {label}
            </label>
            {showInput ? (
                <input
                    ref={inputRef}
                    id={id}
                    type="text"
                    role="combobox"
                    aria-expanded={open}
                    aria-controls={listId}
                    aria-autocomplete="list"
                    aria-invalid={error ? true : undefined}
                    autoComplete="off"
                    value={query}
                    onChange={(e) => {
                        setQuery(e.target.value);
                        setOpen(true);
                    }}
                    onFocus={() => setOpen(true)}
                    onKeyDown={onKey}
                    placeholder={selected ? selected.label : placeholder}
                    className={cx(
                        'mt-1 block w-full rounded-md border bg-white px-3 py-2.5 text-sm shadow-sm placeholder:text-neutral-500',
                        error ? 'border-red-600' : 'border-neutral-300',
                    )}
                />
            ) : (
                <div className={cx('mt-1 flex items-center gap-2 rounded-md border bg-white py-1.5 pl-3 pr-1.5 text-sm shadow-sm', error ? 'border-red-600' : 'border-neutral-300')}>
                    <button type="button" id={id} onClick={startEditing} className="min-w-0 flex-1 truncate py-1 text-left" title="Cambia">
                        <OptionText label={selected!.label} />
                    </button>
                    <button
                        type="button"
                        onClick={() => {
                            onChange('');
                            startEditing();
                        }}
                        aria-label={`Togli ${label.toLowerCase()}`}
                        title="Togli"
                        className="flex h-7 w-7 shrink-0 items-center justify-center rounded text-neutral-500 hover:bg-neutral-100 hover:text-neutral-800"
                    >
                        ×
                    </button>
                </div>
            )}

            {open && showInput && (
                <ul id={listId} role="listbox" className="absolute left-0 right-0 z-30 mt-1 max-h-80 overflow-auto rounded-md border border-neutral-200 bg-white p-1 text-sm shadow-lg">
                    {shown.length === 0 && <li className="px-3 py-2 text-neutral-500">{text ? 'Nessun risultato' : 'Elenco vuoto'}</li>}
                    {shown.map((o, i) => (
                        <li
                            key={o.value}
                            role="option"
                            aria-selected={i === active}
                            onMouseEnter={() => setActive(i)}
                            onMouseDown={(e) => {
                                e.preventDefault();
                                pick(o.value);
                            }}
                            className={cx('cursor-pointer rounded px-3 py-2', i === active && 'bg-neutral-100', o.value === value && 'font-semibold')}
                        >
                            <OptionText label={o.label} />
                        </li>
                    ))}
                    {words.length > 0 && found.length > shown.length && (
                        <li className="px-3 py-1.5 text-xs text-neutral-500">Altri {found.length - shown.length} risultati: continua a scrivere per restringere.</li>
                    )}
                    {canCreate && (
                        <li
                            role="option"
                            aria-selected={active === shown.length}
                            onMouseEnter={() => setActive(shown.length)}
                            onMouseDown={(e) => {
                                e.preventDefault();
                                create();
                            }}
                            className={cx(
                                'cursor-pointer rounded px-3 py-2 font-semibold text-brand-800',
                                shown.length > 0 && 'mt-1 border-t border-neutral-100',
                                active === shown.length && 'bg-brand-50',
                            )}
                        >
                            + {createLabel} “{text}”
                        </li>
                    )}
                </ul>
            )}
            {error && <p className="mt-1 text-sm text-red-700">{error}</p>}
        </div>
    );
}

/** «Peugeot 206 · AA000AA»: la prima parte in evidenza, il resto più piccolo e grigio. */
function OptionText({ label }: { label: string }) {
    const [main, ...rest] = label.split(' · ');
    return (
        <>
            <span>{main}</span>
            {rest.length > 0 && <span className="ml-1.5 text-xs text-neutral-500">· {rest.join(' · ')}</span>}
        </>
    );
}
