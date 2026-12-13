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
                    Le fondamenta della piattaforma sono attive: accesso, isolamento dei dati per rivenditore e area riservata.
                    I moduli operativi non sono ancora disponibili e verranno attivati fase per fase.
                </p>
            </Card>
            <Card title="Moduli in sviluppo">
                <ul className="divide-y divide-neutral-200">
                    {modules.map((m) => (
                        <li key={m.name} className="flex items-center justify-between py-2 text-sm">
                            <span>{m.name}</span>
                            <span className="rounded-full bg-neutral-100 px-2.5 py-0.5 text-xs text-neutral-600">Non ancora disponibile · Fase {m.phase}</span>
                        </li>
                    ))}
                </ul>
            </Card>
        </GestionaleLayout>
    );
}
