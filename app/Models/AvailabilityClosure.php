<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Giorni di chiusura (ferie, festivi): nessun appuntamento prenotabile dal sito. */
class AvailabilityClosure extends Model
{
    use BelongsToTenant;

    protected $fillable = ['starts_on', 'ends_on', 'note'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }
}
