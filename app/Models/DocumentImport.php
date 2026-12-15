<?php

namespace App\Models;

use App\Enums\ImportStatus;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Importazione di un documento di acquisto. I valori in `fields` sono proposte lette dal
 * documento: nessuna scheda viene creata o modificata finché l'utente non conferma.
 *
 * @property ImportStatus $status
 * @property array<string, array{value: mixed, source: string}>|null $fields
 */
class DocumentImport extends Model
{
    use BelongsToTenant;

    protected $attributes = ['status' => 'queued', 'attempts' => 0];

    protected $hidden = ['extracted_text'];

    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'fields' => 'array',
            'warnings' => 'array',
            'details' => 'array',
            'size' => 'integer',
            'attempts' => 'integer',
            'processed_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function stockEntry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
