<?php

use App\Http\Controllers\SystemController;
use Illuminate\Support\Facades\Route;

/*
| Operazioni di sistema per hosting senza SSH (chiave SYSTEM_TOKEN, altrimenti 404).
| Fuori dal gruppo web: niente sessione, cookie o CSRF. Raggiungibili su qualsiasi host servito,
| anche prima che esista un tenant o il database (primo rilascio): niente limitatore su cache,
| la chiave (64 caratteri casuali) non è indovinabile.
*/
Route::prefix('_sistema')->name('system.')->group(function () {
    Route::post('aggiorna', [SystemController::class, 'update'])->name('update');
    Route::post('attivita', [SystemController::class, 'tick'])->name('tick');
    Route::post('prova-smtp', [SystemController::class, 'smtpCheck'])->name('smtp');
    Route::post('ultimi-errori', [SystemController::class, 'recentErrors'])->name('errors');
    Route::post('primo-superadmin', [SystemController::class, 'bootstrapSuperadmin'])->name('superadmin');
});
