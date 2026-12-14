<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Costo aziendale del bilancio. Gli importi net/vat/total valgono per una singola occorrenza
 * (una tantum, una mensilità o un'annualità). Un costo annuale si ripartisce in dodici mesi.
 */
class BusinessCost extends Model
{
    use BelongsToTenant;

    public const CATEGORIES = [
        'rent' => 'Affitto',
        'fuel' => 'Carburante',
        'utilities' => 'Utenze',
        'insurance' => 'Assicurazioni',
        'staff' => 'Personale',
        'consultants' => 'Commercialista e consulenze',
        'marketing' => 'Pubblicità e portali',
        'equipment' => 'Attrezzature',
        'taxes' => 'Tasse e bolli',
        'other' => 'Altro',
    ];

    public const VAT_MODES = [
        'add' => 'Senza IVA: aggiungi l\'IVA',
        'included' => 'IVA inclusa: scorpora l\'IVA',
        'exempt' => 'Senza IVA (esente o fuori campo)',
    ];

    public const VAT_RATES = [22, 10, 5, 4];

    protected $fillable = [
        'description', 'category', 'kind', 'frequency', 'incurred_on', 'starts_on', 'ends_on',
        'amount_cents', 'vat_mode', 'vat_rate', 'deductible_percent', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'incurred_on' => 'immutable_date',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'amount_cents' => 'integer',
            'net_cents' => 'integer',
            'vat_cents' => 'integer',
            'total_cents' => 'integer',
            'vat_rate' => 'integer',
            'deductible_percent' => 'integer',
        ];
    }

    /** Imponibile, IVA e totale di una occorrenza, secondo come è stato scritto l'importo. @return array{net: int, vat: int, total: int} */
    public static function split(int $amountCents, string $vatMode, ?int $rate): array
    {
        $rate = (int) $rate;

        return match ($vatMode) {
            'add' => ['net' => $amountCents, 'vat' => $v = intdiv($amountCents * $rate + 50, 100), 'total' => $amountCents + $v],
            'included' => ['net' => $n = intdiv($amountCents * 100 * 2 + (100 + $rate), (100 + $rate) * 2), 'vat' => $amountCents - $n, 'total' => $amountCents],
            default => ['net' => $amountCents, 'vat' => 0, 'total' => $amountCents],
        };
    }

    public function recompute(): void
    {
        $s = self::split($this->amount_cents, $this->vat_mode, $this->vat_mode === 'exempt' ? null : $this->vat_rate);
        $this->net_cents = $s['net'];
        $this->vat_cents = $s['vat'];
        $this->total_cents = $s['total'];
    }

    public function deductibleCents(int $netCents): int
    {
        return intdiv($netCents * $this->deductible_percent + 50, 100);
    }

    /**
     * Quote mensili del costo tra due date (inclusi): chiave "AAAA-MM" → totale e imponibile.
     * Una tantum: tutto nel mese della data. Mensile: una rata in ogni mese attivo.
     * Annuale: un dodicesimo in ogni mese attivo.
     *
     * @return array<string, array{total: int, net: int}>
     */
    public function monthlyShares(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $out = [];
        if ($this->kind === 'one_off') {
            $d = $this->incurred_on;
            if ($d && $d->betweenIncluded($from, $to)) {
                $out[$d->format('Y-m')] = ['total' => $this->total_cents, 'net' => $this->net_cents];
            }

            return $out;
        }
        if (! $this->starts_on) {
            return $out;
        }
        $start = $this->starts_on->startOfMonth()->max($from->startOfMonth());
        $end = ($this->ends_on ?? $to)->min($to)->startOfMonth();
        $annual = $this->frequency === 'annual';
        for ($m = $start; $m->lte($end); $m = $m->addMonth()) {
            $out[$m->format('Y-m')] = $annual
                ? ['total' => intdiv($this->total_cents + 6, 12), 'net' => intdiv($this->net_cents + 6, 12)]
                : ['total' => $this->total_cents, 'net' => $this->net_cents];
        }

        return $out;
    }
}
