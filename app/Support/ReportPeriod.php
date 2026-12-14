<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** Periodo delle statistiche dai parametri della richiesta (periodo, dal, al). Al massimo tre anni. */
class ReportPeriod
{
    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string} */
    public static function fromRequest(Request $request, string $default = '12mesi'): array
    {
        $preset = (string) $request->query('periodo', $default);
        $today = CarbonImmutable::today();
        $parse = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? CarbonImmutable::parse($v) : null;

        [$from, $to] = match ($preset) {
            'anno' => [$today->startOfYear(), $today->endOfYear()->startOfDay()],
            'anno_scorso' => [$today->subYear()->startOfYear(), $today->subYear()->endOfYear()->startOfDay()],
            'mese' => [$today->startOfMonth(), $today->endOfMonth()->startOfDay()],
            'personalizzato' => [$parse($request->query('dal')) ?? $today->subMonths(11)->startOfMonth(), $parse($request->query('al')) ?? $today],
            default => [$today->subMonths(11)->startOfMonth(), $today->endOfMonth()->startOfDay()],
        };
        if (! in_array($preset, ['anno', 'anno_scorso', 'mese', 'personalizzato'], true)) {
            $preset = '12mesi';
        }
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        // Al massimo tre anni per richiesta.
        if ($from->diffInMonths($to) > 35) {
            $from = $to->subMonths(35)->startOfMonth();
        }

        return [$from, $to, $preset];
    }
}
