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
                ['name' => 'Sito pubblico e catalogo', 'phase' => 9],
                ['name' => 'Bacheca con indicatori', 'phase' => 13],
            ],
        ]);
    }
}
