<?php

namespace App\Enums;

/**
 * Catalogo chiuso dei permessi del tenant. Nessun permesso globale/di piattaforma è qui:
 * i privilegi di piattaforma esistono solo per i superadmin (guard separato).
 */
enum Permission: string
{
    case UsersManage = 'users.manage';
    case SettingsManage = 'settings.manage';
    case AuditView = 'audit.view';
    case EconomicsView = 'economics.view';
    case CustomersManage = 'customers.manage';
    case SuppliersManage = 'suppliers.manage';
    case VehiclesManage = 'vehicles.manage';
    case CostsManage = 'costs.manage';
    case SalesManage = 'sales.manage';
    case SalesCorrect = 'sales.correct';
    case PublicationsManage = 'publications.manage';
    case ImportsManage = 'imports.manage';

    public function label(): string
    {
        return match ($this) {
            self::UsersManage => 'Gestire utenti',
            self::SettingsManage => 'Gestire impostazioni',
            self::AuditView => 'Consultare il registro attività',
            self::EconomicsView => 'Vedere dati economici (acquisti, costi, margini)',
            self::CustomersManage => 'Gestire clienti',
            self::SuppliersManage => 'Gestire fornitori',
            self::VehiclesManage => 'Gestire veicoli e foto',
            self::CostsManage => 'Gestire lavorazioni e costi',
            self::SalesManage => 'Gestire pratiche di vendita',
            self::SalesCorrect => 'Rettificare o annullare vendite confermate',
            self::PublicationsManage => 'Gestire pubblicazioni',
            self::ImportsManage => 'Importare documenti di acquisto',
        };
    }

    /** Permessi riservati agli amministratori: non concedibili agli operatori. */
    public function adminOnly(): bool
    {
        return in_array($this, [self::UsersManage, self::SettingsManage, self::SalesCorrect], true);
    }

    /** @return list<self> */
    public static function forRole(UserRole $role): array
    {
        return match ($role) {
            UserRole::Admin => self::cases(),
            UserRole::Operator => [
                self::CustomersManage,
                self::SuppliersManage,
                self::VehiclesManage,
                self::CostsManage,
                self::SalesManage,
                self::PublicationsManage,
                self::ImportsManage,
            ],
        };
    }

    /** Permessi aggiuntivi concedibili a un operatore. @return list<self> */
    public static function grantableToOperator(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $p) => ! $p->adminOnly() && ! in_array($p, self::forRole(UserRole::Operator), true)
        ));
    }
}
