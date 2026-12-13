import { Head, usePage } from '@inertiajs/react';
import { Card } from '../../Components/ui';
import GestionaleLayout from '../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../types';

type Props = { modules: Array<{ name: string; phase: number }> };

export default function Dashboard({ modules }: Props) {
    const { auth } = usePage<SharedProps>().props;
    return (
        <GestionaleLayout title="Bacheca">
            <Head title="Bacheca" />
            <Card title={`Benvenuto, ${auth?.name}`}>
                <p className="text-sm text-neutral-700">
                    Sono attivi accesso, gestione utenti e permessi, registro attività e impostazioni del rivenditore.
                    I moduli operativi (veicoli, clienti, vendite…) non sono ancora disponibili e verranno attivati fase per fase.
                </p>
            </Card>
            <Card title="Moduli in sviluppo">
                <ul className="divide-y divide-neutral-200">
                    {modules.map((m) => (
                        <li key={m.name} className="flex items-center justify-between gap-3 py-2 text-sm">
                            <span>{m.name}</span>
                            <span className="shrink-0 whitespace-nowrap rounded-full bg-neutral-100 px-2.5 py-0.5 text-xs text-neutral-600">
                                <span className="hidden sm:inline">Non ancora disponibile · </span>Fase {m.phase}
                            </span>
                        </li>
                    ))}
                </ul>
            </Card>
        </GestionaleLayout>
    );
}
