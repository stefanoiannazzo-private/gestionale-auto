<?php

namespace App\Support;

/** Etichette leggibili degli eventi di audit, condivise da gestionale e superadmin. */
final class AuditLabels
{
    private const LABELS = [
        'tenant.created' => 'Tenant creato',
        'tenant.activated' => 'Tenant attivato',
        'tenant.suspended' => 'Tenant sospeso',
        'tenant.domain_added' => 'Dominio aggiunto',
        'tenant.domain_verified' => 'Dominio verificato',
        'tenant.domain_primary' => 'Dominio principale cambiato',
        'tenant.domain_removed' => 'Dominio rimosso',
        'tenant.admin_invitation_reissued' => 'Nuovo link di attivazione (superadmin)',
        'tenant.settings_updated' => 'Impostazioni aggiornate',
        'tenant.logo_updated' => 'Logo aggiornato',
        'tenant.logo_removed' => 'Logo rimosso',
        'inquiry.handled' => 'Richiesta dal sito gestita',
        'inquiry.reopened' => 'Richiesta dal sito riaperta',
        'user.login' => 'Accesso',
        'user.invited' => 'Utente invitato',
        'user.invitation_accepted' => 'Account attivato',
        'user.updated' => 'Utente modificato',
        'user.disabled' => 'Utente disattivato',
        'user.enabled' => 'Utente riattivato',
        'user.access_link_issued' => 'Link di accesso emesso',
        'user.password_reset' => 'Password reimpostata',
        'user.password_changed' => 'Password cambiata',
        'user.password_reset_requested' => 'Recupero password richiesto',
        'customer.created' => 'Cliente registrato',
        'customer.updated' => 'Cliente modificato',
        'customer.archived' => 'Cliente archiviato',
        'customer.restored' => 'Cliente ripristinato',
        'supplier.created' => 'Fornitore registrato',
        'supplier.updated' => 'Fornitore modificato',
        'supplier.archived' => 'Fornitore archiviato',
        'supplier.restored' => 'Fornitore ripristinato',
        'vehicle.created' => 'Veicolo registrato',
        'vehicle.updated' => 'Veicolo modificato',
        'vehicle.status_changed' => 'Stato commerciale cambiato',
        'vehicle.marked_ready' => 'Scheda segnata come pronta',
        'vehicle.marked_draft' => 'Scheda riportata in bozza',
        'vehicle.archived' => 'Scheda veicolo archiviata',
        'vehicle.restored' => 'Scheda veicolo ripristinata',
        'vehicle.cycle_created' => 'Nuovo ingresso in stock',
        'photo.uploaded' => 'Foto caricata',
        'photo.deleted' => 'Foto eliminata',
        'photo.cover_set' => 'Copertina cambiata',
        'photos.reordered' => 'Foto riordinate',
        'document.uploaded' => 'Documento caricato',
        'document.downloaded' => 'Documento scaricato',
        'document.deleted' => 'Documento eliminato',
        'work_order.created' => 'Lavorazione registrata',
        'work_order.updated' => 'Lavorazione modificata',
        'cost.created' => 'Spesa registrata',
        'cost.updated' => 'Spesa modificata',
        'cost.deleted' => 'Spesa eliminata',
        'sale.created' => 'Pratica di vendita creata',
        'sale.updated' => 'Pratica di vendita modificata',
        'sale.confirmed' => 'Vendita confermata',
        'sale.draft_cancelled' => 'Bozza di pratica annullata',
        'sale.corrected' => 'Vendita rettificata',
        'sale.cancelled' => 'Vendita confermata annullata',
        'import.uploaded' => 'Documento di acquisto caricato per importazione',
        'import.viewed' => 'Documento importato consultato',
        'import.confirmed' => 'Dati importati confermati',
        'import.discarded' => 'Importazione scartata',
    ];

    public static function label(string $action): string
    {
        return self::LABELS[$action] ?? $action;
    }
}
