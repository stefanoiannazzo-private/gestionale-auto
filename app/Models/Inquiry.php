<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Richiesta di informazioni arrivata dal sito. Salvata sempre prima di qualunque notifica. */
class Inquiry extends Model
{
    use BelongsToTenant;

    protected $fillable = ['name', 'email', 'phone', 'message'];

    protected $attributes = ['status' => 'new', 'notification_status' => 'pending'];

    protected function casts(): array
    {
        return [
            'privacy_acknowledged_at' => 'datetime',
            'notified_at' => 'datetime',
            'handled_at' => 'datetime',
        ];
    }

    public function stockEntry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
