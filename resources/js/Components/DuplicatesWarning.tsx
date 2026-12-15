import { Link } from '@inertiajs/react';
import { Checkbox } from './ui';

type Duplicate = { id: number; name: string; reason: string; archived: boolean };

/** Mostra i possibili doppioni segnalati dal server e chiede una conferma esplicita. */
export default function DuplicatesWarning({
    raw,
    baseUrl,
    confirmed,
    onConfirm,
    title = 'Possibili anagrafiche già presenti',
    confirmLabel = 'È un soggetto diverso: registra comunque',
    newTab = false,
}: {
    raw?: string;
    baseUrl: string;
    confirmed: boolean;
    onConfirm: (v: boolean) => void;
    title?: string;
    confirmLabel?: string;
    /** Apre le schede in una nuova scheda del browser (es. dentro un pannello, per non perdere i dati scritti). */
    newTab?: boolean;
}) {
    if (!raw) return null;
    let list: Duplicate[] = [];
    try {
        list = JSON.parse(raw);
    } catch {
        return null;
    }
    return (
        <div role="alert" className="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950">
            <p className="font-semibold">{title}</p>
            <p className="mt-1">Controlla prima di proseguire. Nulla viene unito automaticamente.</p>
            <ul className="mt-2 list-inside list-disc">
                {list.map((d) => (
                    <li key={d.id}>
                        {newTab ? (
                            <a href={`${baseUrl}/${d.id}`} target="_blank" rel="noopener" className="font-medium underline">
                                {d.name}
                            </a>
                        ) : (
                            <Link href={`${baseUrl}/${d.id}`} className="font-medium underline">
                                {d.name}
                            </Link>
                        )}{' '}
                        · {d.reason}
                        {d.archived && ' · archiviato'}
                    </li>
                ))}
            </ul>
            <div className="mt-3">
                <Checkbox label={confirmLabel} checked={confirmed} onChange={onConfirm} />
            </div>
        </div>
    );
}
