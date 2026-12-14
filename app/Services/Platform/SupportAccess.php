<?php

namespace App\Services\Platform;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\PlatformAdmin;
use App\Models\SupportSession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Modalità assistente del superadmin.
 *
 * 1. Dall'area superadmin si genera un link monouso (token salvato solo come SHA-256, 2 minuti)
 *    verso il dominio del rivenditore: i domini sono diversi, quindi non si condivide la sessione.
 * 2. Sul dominio del rivenditore il link apre una sessione con l'utente tecnico «Assistenza»
 *    del tenant (users.is_support): ruolo amministratore, nessuna password utilizzabile,
 *    escluso da elenchi, conteggi e notifiche.
 * 3. Ogni ingresso, uscita e azione resta nel registro attività con il nome del superadmin.
 */
class SupportAccess
{
    public const TOKEN_TTL_SECONDS = 120;

    public const MAX_HOURS = 4;

    public const SESSION_KEY = 'support';

    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    /** Genera il link di ingresso. $to: percorso del gestionale da aprire (opzionale). */
    public function issue(Tenant $tenant, PlatformAdmin $admin, ?string $to, string $returnUrl, Request $request): string
    {
        if (! $tenant->isActive()) {
            throw new \DomainException('Il rivenditore non è attivo: la modalità assistente non è disponibile.');
        }
        $domain = $tenant->primaryDomain;
        if (! $domain || ! $domain->isVerified()) {
            throw new \DomainException('Il rivenditore non ha un dominio principale verificato.');
        }

        $base = '/'.config('platform.gestionale_path');
        $path = ($to !== null && preg_match('#^'.preg_quote($base, '#').'(/[A-Za-z0-9/_\-]*)?(\?[A-Za-z0-9=&_\-%.]*)?$#', $to) === 1) ? $to : null;

        $token = Str::random(64);
        SupportSession::query()->create([
            'tenant_id' => $tenant->id,
            'platform_admin_id' => $admin->id,
            'token_hash' => hash('sha256', $token),
            'target_path' => $path,
            'return_url' => $returnUrl,
            'expires_at' => now()->addSeconds(self::TOKEN_TTL_SECONDS),
            'ip_address' => $request->ip(),
        ]);
        $this->audit->log('support.issued', $tenant, ['assistente' => $admin->name], $tenant->id);

        $scheme = $request->getScheme();
        $port = $request->getPort();
        $hostPort = in_array($port, [80, 443], true) ? $domain->host : $domain->host.':'.$port;

        return "{$scheme}://{$hostPort}{$base}/assistenza/{$token}";
    }

    /**
     * Usa il link sul dominio del rivenditore e apre la sessione di assistenza.
     *
     * @return string percorso da aprire
     */
    public function redeem(string $token, Request $request): string
    {
        $tenant = $this->context->getOrFail();

        $support = DB::transaction(function () use ($token, $tenant) {
            $session = SupportSession::query()->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            if (! $session || $session->tenant_id !== $tenant->id || $session->started_at !== null || $session->expires_at->isPast()) {
                return null;
            }
            $admin = $session->admin;
            if (! $admin || ! $admin->is_active) {
                return null;
            }
            $session->forceFill(['started_at' => now()])->save();

            return $session;
        });

        if (! $support) {
            throw new \DomainException('Link di assistenza non valido o scaduto: generane uno nuovo dall\'area superadmin.');
        }

        $user = $this->supportUser();
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('tenant_id', $tenant->id);
        $request->session()->put(self::SESSION_KEY, [
            'id' => $support->id,
            'admin_id' => $support->platform_admin_id,
            'admin_name' => $support->admin->name,
            'started_at' => now()->timestamp,
            'return_url' => $support->return_url,
        ]);
        $this->audit->log('support.started', $user, ['assistente' => $support->admin->name], $tenant->id);

        return $support->target_path ?? '/'.config('platform.gestionale_path');
    }

    /** Chiude la sessione di assistenza e restituisce l'indirizzo dell'area superadmin. */
    public function end(Request $request, string $reason = 'uscita'): string
    {
        $info = $request->session()->get(self::SESSION_KEY);
        $user = Auth::guard('web')->user();
        $tenantId = $this->context->id();

        if (is_array($info)) {
            SupportSession::query()->whereKey($info['id'])->whereNull('ended_at')->update(['ended_at' => now()]);
            $this->audit->log('support.ended', $user, ['assistente' => $info['admin_name'], 'motivo' => $reason], $tenantId);
        }

        Auth::guard('web')->logout();
        $request->session()->forget([self::SESSION_KEY, 'tenant_id']);
        $request->session()->regenerateToken();

        return is_array($info) ? $info['return_url'] : '/'.config('platform.gestionale_path').'/login';
    }

    /** @return array{admin_name: string, started_at: int}|null */
    public static function current(Request $request): ?array
    {
        $info = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        return is_array($info) ? $info : null;
    }

    public static function expired(array $info): bool
    {
        return now()->timestamp - (int) $info['started_at'] > self::MAX_HOURS * 3600;
    }

    /** Utente tecnico del tenant, creato al primo ingresso. */
    private function supportUser(): User
    {
        $user = User::query()->where('is_support', true)->first();
        if ($user) {
            return $user;
        }

        $user = new User;
        $user->forceFill([
            'name' => 'Assistenza COMETOWEB',
            'email' => 'assistenza@supporto.invalid',
            'role' => UserRole::Admin,
            'status' => UserStatus::Active,
            'is_support' => true,
            // Password casuale mai comunicata: l'accesso con email e password è comunque bloccato.
            'password' => Str::random(64),
        ])->save();

        return $user;
    }
}
