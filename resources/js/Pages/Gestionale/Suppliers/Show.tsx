import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { CostCell, DeleteWork, ReleaseDate, WorkLink, WorkStatus, workToDelete, type WorkRow } from '../../../Components/costs';
import { Button, Card, EmptyState, cx, formatDate, formatDateTime } from '../../../Components/ui';
import GestionaleLayout from '../../../Layouts/GestionaleLayout';
import type { SharedProps } from '../../../types';

type Props = {
    supplier: {
        id: number;
        company_name: string;
        address_line: string;
        vat_number: string | null;
        email: string | null;
        phone: string | null;
        notes: string | null;
        archived_at: string | null;
    };
    works: WorkRow[];
    worksAvailable: boolean;
    canCosts: boolean;
    products: Product[];
    canEconomics: boolean;
};
type Product = {
    id: number;
    code: string | null;
    description: string;
    unit: string | null;
    price: string | null;
    vat_rate: number | null;
    last_purchased_on: string | null;
    times_purchased: number;
    source: 'manual' | 'invoice';
    notes: string | null;
};

function Item({ label, value }: { label: string; value: string | null }) {
    return (
        <div>
            <dt className="text-xs text-neutral-500">{label}</dt>
            <dd className="text-sm">{value || '—'}</dd>
        </div>
    );
}

export default function Show({ supplier, works, worksAvailable, canCosts, products, canEconomics }: Props) {
    const { gestionalePath } = usePage<SharedProps>().props;
    const url = `${gestionalePath}/fornitori/${supplier.id}`;
    return (
        <GestionaleLayout
            title={supplier.company_name}
            actions={
                <div className="flex gap-2">
                    <Link href={`${url}/modifica`} className="rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">
                        Modifica
                    </Link>
                    {supplier.archived_at ? (
                        <Button variant="secondary" type="button" onClick={() => router.post(`${url}/ripristina`, {}, { preserveScroll: true })}>
                            Ripristina
                        </Button>
                    ) : (
                        <Button variant="secondary" type="button" onClick={() => router.post(`${url}/archivia`, {}, { preserveScroll: true })}>
                            Archivia
                        </Button>
                    )}
                </div>
            }
        >
            <Head title={supplier.company_name} />
            {supplier.archived_at && (
                <p className="rounded-md border border-neutral-300 bg-neutral-100 px-4 py-2 text-sm">Fornitore archiviato il {formatDateTime(supplier.archived_at)}: non compare negli elenchi.</p>
            )}
            <Card title="Dati">
                <dl className="grid gap-4 sm:grid-cols-2">
                    <Item label="Indirizzo" value={supplier.address_line} />
                    <Item label="Partita IVA" value={supplier.vat_number} />
                    <Item label="Telefono" value={supplier.phone} />
                    <Item label="Email" value={supplier.email} />
                </dl>
            </Card>
            {supplier.notes && (
                <Card title="Note">
                    <p className="whitespace-pre-line text-sm">{supplier.notes}</p>
                </Card>
            )}
            <ProductsCard url={url} products={products} canEconomics={canEconomics} />
            <Card title="Storico lavorazioni">
                {!worksAvailable ? null : works.length === 0 ? (
                    <EmptyState>Nessuna lavorazione affidata a questo fornitore.</EmptyState>
                ) : (
                    <ul className="divide-y divide-neutral-100">
                        {works.map((w) => (
                            <li key={w.id} className={w.overdue ? '-mx-2 rounded-md bg-red-50 px-2' : ''}>
                                <div className="flex flex-wrap items-start justify-between gap-3 py-3">
                                    <div className="min-w-0">
                                        <p className="text-sm">
                                            {canCosts ? <WorkLink w={w} base={gestionalePath}>{w.description}</WorkLink> : <span className="font-medium">{w.description}</span>}
                                        </p>
                                        {w.vehicle && (
                                            <p className="text-xs text-neutral-600">
                                                <Link href={`${gestionalePath}/veicoli/${w.vehicle.id}#costi`} className="hover:underline">
                                                    {w.vehicle.title}
                                                    {w.vehicle.plate ? ` · ${w.vehicle.plate}` : ''}
                                                </Link>
                                            </p>
                                        )}
                                        <p className="mt-1 text-xs">
                                            <ReleaseDate w={w} />
                                        </p>
                                    </div>
                                    <div className="flex items-start gap-2">
                                        <div className="flex flex-col items-start gap-1 text-sm sm:items-end">
                                            <WorkStatus w={w} />
                                            <CostCell cost={w.cost} />
                                        </div>
                                        {canCosts && <DeleteWork work={workToDelete(w, supplier.company_name)} base={gestionalePath} />}
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </GestionaleLayout>
    );
}

/** Lista prodotti: si popola dalle fatture confermate o a mano; si cerca per codice o descrizione. */
function ProductsCard({ url, products, canEconomics }: { url: string; products: Product[]; canEconomics: boolean }) {
    const [q, setQ] = useState('');
    const [editing, setEditing] = useState<number | 'new' | null>(null);
    const [askDelete, setAskDelete] = useState<number | null>(null);
    const term = q.trim().toLowerCase();
    const shown = term === '' ? products : products.filter((p) => `${p.code ?? ''} ${p.description}`.toLowerCase().includes(term));

    return (
        <div id="prodotti">
            <Card
                title={`Lista prodotti (${products.length})`}
                actions={
                    editing === null ? (
                        <Button type="button" variant="secondary" onClick={() => setEditing('new')}>
                            Aggiungi prodotto
                        </Button>
                    ) : undefined
                }
            >
                <p className="mb-3 text-sm text-neutral-600">
                    Si riempie da sola con le fatture importate di questo fornitore; puoi anche aggiungere o correggere i prodotti a mano.{canEconomics ? ' Il prezzo è l\'ultimo pagato, per unità e senza IVA.' : ''}
                </p>
                {editing === 'new' && <ProductForm url={url} canEconomics={canEconomics} onDone={() => setEditing(null)} />}
                {products.length > 8 && (
                    <input
                        type="search"
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        placeholder="Cerca per codice o descrizione"
                        aria-label="Cerca prodotto"
                        className="mb-3 w-full rounded-md border border-neutral-300 px-2.5 py-1.5 text-sm"
                    />
                )}
                {products.length === 0 ? (
                    <EmptyState>Nessun prodotto: arriveranno con la prima fattura importata, oppure aggiungili a mano.</EmptyState>
                ) : (
                    <ul className="divide-y divide-neutral-100">
                        {shown.map((p) =>
                            editing === p.id ? (
                                <li key={p.id} className="py-2">
                                    <ProductForm url={url} canEconomics={canEconomics} product={p} onDone={() => setEditing(null)} />
                                </li>
                            ) : (
                                <li key={p.id} className="flex flex-wrap items-start justify-between gap-3 py-2.5">
                                    <div className="min-w-0">
                                        <p className="text-sm font-medium">{p.description}</p>
                                        <p className="text-xs text-neutral-600">
                                            {p.code ? `Cod. ${p.code}` : 'Senza codice'}
                                            {p.times_purchased > 0 ? ` · acquistato ${p.times_purchased === 1 ? '1 volta' : `${p.times_purchased} volte`}` : ''}
                                            {p.last_purchased_on ? `, l'ultima il ${formatDate(p.last_purchased_on)}` : ''}
                                            {p.source === 'manual' ? ' · inserito a mano' : ''}
                                        </p>
                                        {p.notes && <p className="text-xs text-neutral-500">{p.notes}</p>}
                                    </div>
                                    <div className="flex flex-col items-end gap-1">
                                        {canEconomics && p.price && (
                                            <span className="text-sm font-semibold whitespace-nowrap">
                                                {p.price} €{p.unit ? ` / ${p.unit}` : ''}
                                                {p.vat_rate !== null ? <span className="font-normal text-neutral-500"> + IVA {p.vat_rate}%</span> : null}
                                            </span>
                                        )}
                                        <span className="flex gap-3 text-xs">
                                            <button type="button" className="text-brand-800 hover:underline" onClick={() => setEditing(p.id)}>
                                                Modifica
                                            </button>
                                            {askDelete === p.id ? (
                                                <>
                                                    <button type="button" className="font-semibold text-red-700" onClick={() => router.delete(`${url}/prodotti/${p.id}`, { preserveScroll: true })}>
                                                        Sì, togli
                                                    </button>
                                                    <button type="button" onClick={() => setAskDelete(null)}>
                                                        No
                                                    </button>
                                                </>
                                            ) : (
                                                <button type="button" className="text-neutral-600 hover:text-red-700" onClick={() => setAskDelete(p.id)}>
                                                    Togli
                                                </button>
                                            )}
                                        </span>
                                    </div>
                                </li>
                            ),
                        )}
                        {shown.length === 0 && <li className="py-3 text-sm text-neutral-600">Nessun prodotto corrisponde alla ricerca.</li>}
                    </ul>
                )}
            </Card>
        </div>
    );
}

function ProductForm({ url, canEconomics, product, onDone }: { url: string; canEconomics: boolean; product?: Product; onDone: () => void }) {
    const form = useForm({
        code: product?.code ?? '',
        description: product?.description ?? '',
        unit: product?.unit ?? '',
        price: product?.price ?? '',
        vat_rate: product?.vat_rate !== null && product?.vat_rate !== undefined ? String(product.vat_rate) : '22',
        notes: product?.notes ?? '',
    });
    const e = form.errors as Record<string, string | undefined>;
    function submit(ev: FormEvent) {
        ev.preventDefault();
        const opts = { preserveScroll: true, onSuccess: onDone };
        if (product) form.put(`${url}/prodotti/${product.id}`, opts);
        else form.post(`${url}/prodotti`, opts);
    }
    const input = (key: keyof typeof form.data, label: string, extra = '') => (
        <label className={cx('block text-xs text-neutral-700', extra)}>
            {label}
            <input
                value={form.data[key]}
                onChange={(x) => form.setData(key, x.target.value)}
                className={cx('mt-0.5 w-full rounded-md border px-2 py-1.5 text-sm', e[key] ? 'border-red-500' : 'border-neutral-300')}
                inputMode={key === 'price' || key === 'vat_rate' ? 'decimal' : undefined}
            />
            {e[key] && <span className="mt-0.5 block text-xs text-red-700">{e[key]}</span>}
        </label>
    );
    return (
        <form onSubmit={submit} noValidate className="mb-3 rounded-md border border-neutral-200 bg-neutral-50 p-3">
            <div className="grid gap-2 sm:grid-cols-6">
                {input('code', 'Codice', 'sm:col-span-2')}
                {input('description', 'Descrizione', 'sm:col-span-4')}
                {input('unit', 'Unità (pz, l…)', 'sm:col-span-2')}
                {canEconomics && input('price', 'Prezzo unitario senza IVA', 'sm:col-span-2')}
                {canEconomics && input('vat_rate', 'IVA %', 'sm:col-span-2')}
                {input('notes', 'Note', 'sm:col-span-6')}
            </div>
            <div className="mt-3 flex gap-3">
                <Button type="submit" disabled={form.processing}>
                    {product ? 'Salva' : 'Aggiungi'}
                </Button>
                <Button type="button" variant="secondary" onClick={onDone}>
                    Annulla
                </Button>
            </div>
        </form>
    );
}
