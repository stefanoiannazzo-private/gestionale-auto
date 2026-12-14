<?php

namespace App\Services\Audit;

use App\Http\Middleware\ResolveTenantFromHost;
use App\Models\AuditLog;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Services\Platform\SupportAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /** Chiavi che non devono mai finire nell'audit. */
    private const FORBIDDEN_KEYS = ['password', 'token', 'secret', 'api_key', 'credentials'];

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function log(string $action, ?Model $subject = null, array $metadata = [], ?int $tenantId = null): AuditLog
    {
        [$actorType, $actorId] = $this->actor();

        // Modalità assistente: ogni azione porta il nome del superadmin che la compie.
        $support = SupportAccess::current(request());
        if ($support !== null && $actorType === 'user') {
            $metadata['assistente'] ??= $support['admin_name'];
        }

        $metadata = Arr::where($metadata, function ($value, $key) {
            foreach (self::FORBIDDEN_KEYS as $forbidden) {
                if (str_contains(strtolower((string) $key), $forbidden)) {
                    return false;
                }
            }

            return true;
        });

        return AuditLog::query()->create([
            'tenant_id' => $tenantId,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'metadata' => $metadata ?: null,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    /**
     * @return array{0: string, 1: int|null}
     */
    private function actor(): array
    {
        // Nel gestionale conta l'utente del gestionale, anche se sullo stesso dominio è aperta l'area superadmin.
        $tenantArea = request()->attributes->get(ResolveTenantFromHost::AREA) === 'tenant';
        if ($tenantArea && Auth::guard('web')->hasUser() && Auth::guard('web')->user() instanceof User) {
            return ['user', Auth::guard('web')->id()];
        }

        $platform = Auth::guard('platform')->user();
        if ($platform instanceof PlatformAdmin) {
            return ['platform_admin', $platform->getKey()];
        }

        if (Auth::guard('web')->hasUser()) {
            $user = Auth::guard('web')->user();
            if ($user instanceof User) {
                return ['user', $user->getKey()];
            }
        }

        return ['system', null];
    }
}
