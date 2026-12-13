<?php

namespace App\Models;

use App\Enums\AddressType;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class CustomerAddress extends Model
{
    use BelongsToTenant;

    protected $fillable = ['type', 'street', 'postal_code', 'city', 'province', 'country'];

    protected function casts(): array
    {
        return ['type' => AddressType::class];
    }

    /** @return array<string, string|null> */
    public function toFormArray(): array
    {
        return $this->only(['street', 'postal_code', 'city', 'province', 'country']);
    }

    public function oneLine(): string
    {
        $cityLine = trim(implode(' ', array_filter([$this->postal_code, $this->city, $this->province ? "({$this->province})" : null])));

        return implode(', ', array_filter([$this->street, $cityLine, $this->country !== 'IT' ? $this->country : null]));
    }
}
