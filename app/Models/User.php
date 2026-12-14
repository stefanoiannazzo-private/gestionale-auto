<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Utente di un tenant. Tutte le query sono limitate al tenant del contesto (BelongsToTenant).
 *
 * @property int $id
 * @property int $tenant_id
 * @property UserRole $role
 * @property UserStatus $status
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToTenant, HasFactory, Notifiable;

    // tenant_id, role e status non sono mass-assignable: si impostano solo da servizi dedicati.
    protected $fillable = ['name', 'email'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'permissions' => 'array',
            'disabled_at' => 'datetime',
            'status' => UserStatus::class,
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_support' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /** Utente tecnico della modalità assistente del superadmin (non è una persona del rivenditore). */
    public function isSupport(): bool
    {
        return (bool) $this->is_support;
    }

    /** Le schede utente del gestionale non trovano mai l'utente tecnico dell'assistenza. */
    public function resolveRouteBinding($value, $field = null)
    {
        return $this->newQuery()->people()->where($field ?? $this->getRouteKeyName(), $value)->first();
    }

    /** Solo le persone del rivenditore, senza l'utente tecnico dell'assistenza. */
    public function scopePeople($query)
    {
        return $query->where($this->qualifyColumn('is_support'), false);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /**
     * Permessi effettivi: quelli del ruolo più gli aggiuntivi concessi, limitati al catalogo
     * e, per gli operatori, ai soli permessi concedibili (difesa contro dati alterati).
     *
     * @return list<Permission>
     */
    public function effectivePermissions(): array
    {
        $base = Permission::forRole($this->role);

        if ($this->role === UserRole::Admin) {
            return $base;
        }

        $grantable = Permission::grantableToOperator();
        $extra = array_values(array_filter(array_map(
            fn ($value) => is_string($value) ? Permission::tryFrom($value) : null,
            $this->permissions ?? []
        ), fn (?Permission $p) => $p !== null && in_array($p, $grantable, true)));

        return array_values(array_unique([...$base, ...$extra], SORT_REGULAR));
    }

    public function hasPermission(Permission $permission): bool
    {
        return $this->isActive() && in_array($permission, $this->effectivePermissions(), true);
    }
}
