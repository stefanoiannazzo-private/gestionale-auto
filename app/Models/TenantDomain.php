<?php

namespace App\Models;

use App\Enums\DomainType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Host registrato di un tenant. Non usa TenantScope: è la tabella con cui si risolve
 * il tenant a partire dall'host, ed è gestita solo dal superadmin.
 */
class TenantDomain extends Model
{
    protected $fillable = ['host', 'type', 'is_primary'];

    protected function casts(): array
    {
        return [
            'type' => DomainType::class,
            'is_primary' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public static function normalizeHost(string $host): string
    {
        return rtrim(strtolower(trim($host)), '.');
    }
}
