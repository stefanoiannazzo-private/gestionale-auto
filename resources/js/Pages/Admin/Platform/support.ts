import { router } from '@inertiajs/react';

/** Entra nel gestionale del rivenditore in modalità assistente, opzionalmente su una pagina precisa. */
export function enterAsSupport(tenantId: number, to?: string) {
    router.post(`/admin/tenants/${tenantId}/assistenza`, to ? { to } : {});
}
