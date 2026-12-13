import { Field } from './ui';

export type Address = { street: string; postal_code: string; city: string; province: string; country: string };

export const emptyAddress = (): Address => ({ street: '', postal_code: '', city: '', province: '', country: 'IT' });

export function toAddress(a?: Partial<Record<keyof Address, string | null>> | null): Address {
    return {
        street: a?.street ?? '',
        postal_code: a?.postal_code ?? '',
        city: a?.city ?? '',
        province: a?.province ?? '',
        country: a?.country ?? 'IT',
    };
}

export default function AddressFields({
    value,
    onChange,
    errors,
    prefix,
    required = false,
}: {
    value: Address;
    onChange: (a: Address) => void;
    errors: Record<string, string | undefined>;
    prefix: string;
    required?: boolean;
}) {
    const set = (k: keyof Address) => (e: { target: { value: string } }) => onChange({ ...value, [k]: e.target.value });
    return (
        <div className="grid gap-4 sm:grid-cols-6">
            <Field label="Via e numero civico" required={required} className="sm:col-span-6" value={value.street} onChange={set('street')} error={errors[`${prefix}.street`]} />
            <Field label="Comune" required={required} className="sm:col-span-3" value={value.city} onChange={set('city')} error={errors[`${prefix}.city`]} />
            <Field label="Prov." className="sm:col-span-1" maxLength={4} value={value.province} onChange={set('province')} error={errors[`${prefix}.province`]} />
            <Field label="CAP" className="sm:col-span-1" inputMode="numeric" value={value.postal_code} onChange={set('postal_code')} error={errors[`${prefix}.postal_code`]} />
            <Field label="Paese" className="sm:col-span-1" maxLength={2} value={value.country} onChange={(e) => onChange({ ...value, country: e.target.value.toUpperCase() })} error={errors[`${prefix}.country`]} hint="IT, DE…" />
        </div>
    );
}
