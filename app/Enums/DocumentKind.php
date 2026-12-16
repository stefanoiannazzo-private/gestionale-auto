<?php

namespace App\Enums;

/** Le due sezioni di «Importa documento». I layout di ciascuna sono in config/imports.php. */
enum DocumentKind: string
{
    case VehicleContract = 'vehicle_contract';
    case SupplierInvoice = 'supplier_invoice';

    public function label(): string
    {
        return match ($this) {
            self::VehicleContract => 'Contratti auto',
            self::SupplierInvoice => 'Fatture fornitori',
        };
    }

    /** Nome della sezione nell'indirizzo (?sezione=...). */
    public function slug(): string
    {
        return match ($this) {
            self::VehicleContract => 'contratti',
            self::SupplierInvoice => 'fatture',
        };
    }

    public static function fromSlug(?string $slug): self
    {
        return $slug === 'fatture' ? self::SupplierInvoice : self::VehicleContract;
    }

    /** @return array<string, array{label: string, parser: class-string, hint?: string}> */
    public function layouts(): array
    {
        return config('imports.layouts.'.$this->value, []);
    }
}
