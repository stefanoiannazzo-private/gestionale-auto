<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Appuntamento in agenda. Dal sito nasce «requested» e occupa subito l'orario;
 * il rivenditore lo conferma (email al cliente) o lo rifiuta. Data e ore sono locali (config agenda.timezone).
 */
class Appointment extends Model
{
    use BelongsToTenant;

    /** Stati che occupano l'orario. */
    public const ACTIVE = ['requested', 'confirmed'];

    public const STATUS_LABELS = [
        'requested' => 'Da confermare',
        'confirmed' => 'Confermato',
        'declined' => 'Rifiutato',
        'cancelled' => 'Annullato',
    ];

    protected $fillable = ['name', 'email', 'phone', 'notes'];

    protected $attributes = ['status' => 'requested', 'source' => 'site', 'notification_status' => 'pending'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'privacy_acknowledged_at' => 'datetime',
            'notified_at' => 'datetime',
            'customer_notified_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function stockEntry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function startHm(): string
    {
        return substr((string) $this->start_time, 0, 5);
    }

    public function endHm(): string
    {
        return substr((string) $this->end_time, 0, 5);
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->date->format('Y-m-d').' '.$this->startHm(), config('agenda.timezone'));
    }

    public function endsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->date->format('Y-m-d').' '.$this->endHm(), config('agenda.timezone'));
    }

    /** «giovedì 18 dicembre 2026 alle 10:30» */
    public function whenLabel(): string
    {
        return $this->startsAt()->locale('it')->isoFormat('dddd D MMMM YYYY').' alle '.$this->startHm();
    }
}
