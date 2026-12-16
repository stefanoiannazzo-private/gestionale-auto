<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    use BelongsToTenant;

    protected $fillable = ['company_name', 'street', 'postal_code', 'city', 'province', 'country', 'vat_number', 'email', 'phone', 'notes'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    public function scopeSearch(Builder $query, string $term): void
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
        $query->where(fn (Builder $q) => $q->where('company_name', 'like', $like)
            ->orWhere('vat_number', 'like', $like)
            ->orWhere('city', 'like', $like)
            ->orWhere('email', 'like', $like)
            ->orWhere('phone', 'like', $like));
    }

    public function addressLine(): string
    {
        $cityLine = trim(implode(' ', array_filter([$this->postal_code, $this->city, $this->province ? "({$this->province})" : null])));

        return implode(', ', array_filter([$this->street, $cityLine]));
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(SupplierProduct::class);
    }
}
