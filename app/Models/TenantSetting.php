<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class TenantSetting extends Model
{
    use BelongsToTenant;

    public const EDITABLE = [
        'display_name', 'legal_name', 'vat_number', 'email', 'phone', 'whatsapp',
        'address_street', 'address_city', 'address_province', 'address_postal_code',
        'iban', 'opening_hours', 'about', 'show_negotiating_on_site', 'tagline', 'privacy_text', 'cookie_text',
    ];

    protected $fillable = self::EDITABLE;

    /** Allineato al default del database: un record appena creato espone il valore corretto. */
    protected $attributes = [
        'show_negotiating_on_site' => true,
        'appointments_enabled' => true,
        'appointment_slot_minutes' => 30,
        'appointment_min_notice_hours' => 12,
        'appointment_days_ahead' => 30,
    ];

    protected function casts(): array
    {
        return [
            'show_negotiating_on_site' => 'boolean',
            'appointments_enabled' => 'boolean',
            'appointment_slot_minutes' => 'integer',
            'appointment_min_notice_hours' => 'integer',
            'appointment_days_ahead' => 'integer',
        ];
    }

    /** Impostazioni del tenant corrente (create vuote al primo accesso). */
    public static function current(): self
    {
        return self::query()->firstOrCreate([]);
    }
}
