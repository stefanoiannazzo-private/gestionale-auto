<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stato d'uso del veicolo, compilato nella scheda del ciclo di stock. Il PDF generato è un
 * documento del ciclo (categoria condition_report) e viene allegato anche al contratto.
 */
class ConditionReport extends Model
{
    use BelongsToTenant;

    public const GRADES = ['A', 'B', 'C', 'D', 'E'];

    protected $fillable = [
        'revision_due', 'bodywork', 'glass', 'tyres', 'interior',
        'engine_grade', 'gearbox_grade', 'differential_grade', 'notes',
    ];

    public function stockEntry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
