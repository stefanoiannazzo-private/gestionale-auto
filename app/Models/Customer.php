<?php

namespace App\Models;

use App\Enums\AddressType;
use App\Enums\CustomerKind;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property CustomerKind $kind
 */
class Customer extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'kind', 'first_name', 'last_name', 'company_name', 'contact_name', 'vat_number',
        'tax_code', 'birth_place', 'birth_date', 'email', 'phone', 'domicile_same_as_residence', 'notes',
    ];

    protected $attributes = ['domicile_same_as_residence' => true];

    protected function casts(): array
    {
        return [
            'kind' => CustomerKind::class,
            'domicile_same_as_residence' => 'boolean',
            'archived_at' => 'datetime',
            'birth_date' => 'date',
        ];
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function address(AddressType $type): ?CustomerAddress
    {
        return $this->addresses->firstWhere('type', $type);
    }

    /** Indirizzo principale: residenza per i privati, sede per le aziende. */
    public function primaryAddressType(): AddressType
    {
        return $this->kind === CustomerKind::Company ? AddressType::RegisteredOffice : AddressType::Residence;
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class)->orderByDesc('id');
    }

    public function displayName(): string
    {
        return $this->kind === CustomerKind::Company
            ? (string) $this->company_name
            : trim($this->last_name.' '.$this->first_name);
    }

    /** Etichetta usata nelle ricerche a tendina (es. nuova pratica di vendita). */
    public function optionLabel(): string
    {
        return $this->displayName().($this->vat_number ? ' · P.IVA '.$this->vat_number : ($this->tax_code ? ' · '.$this->tax_code : ''));
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    public function scopeSearch(Builder $query, string $term): void
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
        $query->where(function (Builder $q) use ($like) {
            $q->where('last_name', 'like', $like)
                ->orWhere('first_name', 'like', $like)
                ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) like ?", [$like])
                ->orWhereRaw("CONCAT_WS(' ', last_name, first_name) like ?", [$like])
                ->orWhere('company_name', 'like', $like)
                ->orWhere('contact_name', 'like', $like)
                ->orWhere('vat_number', 'like', $like)
                ->orWhere('tax_code', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like);
        });
    }
}
