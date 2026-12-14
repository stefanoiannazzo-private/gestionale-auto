<?php

namespace App\Services\Customers;

use App\Enums\AddressType;
use App\Enums\CustomerKind;
use App\Models\Customer;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class CustomerService
{
    public function __construct(private readonly AuditLogger $audit, private readonly TenantContext $context) {}

    /**
     * Crea o aggiorna un cliente con i suoi indirizzi in un'unica transazione.
     * Il domicilio viene salvato solo se diverso dalla residenza; i campi non pertinenti al tipo
     * di soggetto vengono azzerati, così non restano dati incoerenti.
     *
     * @param  array<string, mixed>  $data  dati già validati
     */
    public function save(?Customer $customer, array $data, User $actor): Customer
    {
        return DB::transaction(function () use ($customer, $data, $actor) {
            $isNew = $customer === null;
            $customer ??= new Customer;
            $kind = CustomerKind::from($data['kind']);

            $customer->fill([
                'kind' => $kind,
                'first_name' => $kind === CustomerKind::Private ? $data['first_name'] : null,
                'last_name' => $kind === CustomerKind::Private ? $data['last_name'] : null,
                'company_name' => $kind === CustomerKind::Company ? $data['company_name'] : null,
                'contact_name' => $kind === CustomerKind::Company ? ($data['contact_name'] ?? null) : null,
                'vat_number' => $kind === CustomerKind::Company ? $data['vat_number'] : null,
                'tax_code' => $data['tax_code'] ?? null,
                'birth_place' => $kind === CustomerKind::Private ? ($data['birth_place'] ?? null) : null,
                'birth_date' => $kind === CustomerKind::Private ? ($data['birth_date'] ?? null) : null,
                'email' => isset($data['email']) ? strtolower($data['email']) : null,
                'phone' => $data['phone'] ?? null,
                'domicile_same_as_residence' => $kind === CustomerKind::Company ? true : (bool) $data['domicile_same_as_residence'],
                'notes' => $data['notes'] ?? null,
            ]);
            if ($isNew) {
                $customer->created_by = $actor->id;
            }
            $dirty = array_keys($customer->getDirty());
            $customer->save();

            $primary = $customer->primaryAddressType();
            $this->putAddress($customer, $primary, $data['address']);

            // Rimuove indirizzi non più pertinenti (es. cambio da privato ad azienda).
            $keep = [$primary->value];
            if ($kind === CustomerKind::Private && ! $customer->domicile_same_as_residence) {
                $this->putAddress($customer, AddressType::Domicile, $data['domicile']);
                $keep[] = AddressType::Domicile->value;
            }
            $customer->addresses()->whereNotIn('type', $keep)->delete();

            $this->audit->log($isNew ? 'customer.created' : 'customer.updated', $customer, $isNew ? [] : ['fields' => $dirty], $this->context->id());

            return $customer->load('addresses');
        });
    }

    public function archive(Customer $customer): void
    {
        $customer->archived_at = now();
        $customer->save();
        $this->audit->log('customer.archived', $customer, [], $this->context->id());
    }

    public function restore(Customer $customer): void
    {
        $customer->archived_at = null;
        $customer->save();
        $this->audit->log('customer.restored', $customer, [], $this->context->id());
    }

    /**
     * Possibili doppioni nel tenant (nessuna fusione automatica: solo segnalazione).
     *
     * @param  array<string, mixed>  $data
     * @return list<array{id: int, name: string, reason: string, archived: bool}>
     */
    public function possibleDuplicates(array $data, ?int $exceptId = null): array
    {
        $checks = [];
        if (! empty($data['vat_number']) && $data['kind'] === CustomerKind::Company->value) {
            $checks[] = ['vat_number', $data['vat_number'], 'stessa partita IVA'];
        }
        if (! empty($data['tax_code'])) {
            $checks[] = ['tax_code', $data['tax_code'], 'stesso codice fiscale'];
        }
        if (! empty($data['email'])) {
            $checks[] = ['email', strtolower($data['email']), 'stessa email'];
        }

        $found = [];
        foreach ($checks as [$column, $value, $reason]) {
            Customer::query()->where($column, $value)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->limit(5)->get()
                ->each(function (Customer $c) use (&$found, $reason) {
                    $found[$c->id] ??= ['id' => $c->id, 'name' => $c->displayName(), 'reason' => $reason, 'archived' => $c->archived_at !== null];
                });
        }

        $byName = Customer::query()->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId));
        if ($data['kind'] === CustomerKind::Private->value && ! empty($data['first_name']) && ! empty($data['last_name'])) {
            $byName->where('kind', 'private')->where('first_name', $data['first_name'])->where('last_name', $data['last_name']);
        } elseif ($data['kind'] === CustomerKind::Company->value && ! empty($data['company_name'])) {
            $byName->where('kind', 'company')->where('company_name', $data['company_name']);
        } else {
            $byName = null;
        }
        $byName?->limit(5)->get()->each(function (Customer $c) use (&$found) {
            $found[$c->id] ??= ['id' => $c->id, 'name' => $c->displayName(), 'reason' => 'stesso nominativo', 'archived' => $c->archived_at !== null];
        });

        return array_values($found);
    }

    /**
     * @param  array<string, string|null>  $address
     */
    private function putAddress(Customer $customer, AddressType $type, array $address): void
    {
        $row = $customer->addresses()->firstOrNew(['type' => $type]);
        $row->fill([
            'street' => $address['street'],
            'postal_code' => $address['postal_code'] ?? null,
            'city' => $address['city'],
            'province' => isset($address['province']) ? strtoupper($address['province']) : null,
            'country' => strtoupper($address['country'] ?? 'IT'),
        ]);
        $row->save();
    }
}
