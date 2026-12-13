<?php

namespace App\Http\Controllers\Gestionale;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        // Le sezioni operative arrivano nelle fasi successive: qui sono dichiarate come non ancora disponibili.
        return Inertia::render('Gestionale/Dashboard', [
            'modules' => [
                ['name' => 'Utenti e permessi', 'phase' => 2],
                ['name' => 'Clienti e fornitori', 'phase' => 3],
                ['name' => 'Veicoli, acquisti e galleria', 'phase' => 4],
                ['name' => 'Lavorazioni e costi', 'phase' => 5],
                ['name' => 'Pratiche di vendita', 'phase' => 6],
                ['name' => 'Importazione documenti', 'phase' => 7],
                ['name' => 'Pubblicazioni e canali', 'phase' => 8],
            ],
        ]);
    }
}
