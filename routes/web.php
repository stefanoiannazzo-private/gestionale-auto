<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Gestionale;
use App\Http\Controllers\Site\RootController;
use Illuminate\Support\Facades\Route;

/*
| Host centrale (PLATFORM_CENTRAL_HOSTS): solo /admin. Domini tenant: sito alla radice e
| gestionale sotto /{PLATFORM_GESTIONALE_PATH}. Host sconosciuti: 404 (ResolveTenantFromHost).
*/

Route::get('/', RootController::class)->name('root');

// ---- Area superadmin (solo host centrali) ----
Route::middleware(['central', 'noindex'])->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest:platform')->group(function () {
        Route::get('login', [Admin\AuthController::class, 'create'])->name('login');
        Route::post('login', [Admin\AuthController::class, 'store'])->name('login.store');
    });

    Route::middleware(['auth:platform', 'platform.admin'])->group(function () {
        Route::post('logout', [Admin\AuthController::class, 'destroy'])->name('logout');
        Route::redirect('/', '/admin/tenants');

        Route::get('tenants', [Admin\TenantController::class, 'index'])->name('tenants.index');
        Route::get('tenants/create', [Admin\TenantController::class, 'create'])->name('tenants.create');
        Route::post('tenants', [Admin\TenantController::class, 'store'])->name('tenants.store');
        Route::get('tenants/{tenant}', [Admin\TenantController::class, 'show'])->name('tenants.show');
        Route::post('tenants/{tenant}/activate', [Admin\TenantController::class, 'activate'])->name('tenants.activate');
        Route::post('tenants/{tenant}/suspend', [Admin\TenantController::class, 'suspend'])->name('tenants.suspend');
        Route::post('tenants/{tenant}/admins/{user}/invitation', [Admin\TenantController::class, 'reissueInvitation'])
            ->whereNumber('user')->name('tenants.invitation');

        Route::scopeBindings()->group(function () {
            Route::post('tenants/{tenant}/domains', [Admin\DomainController::class, 'store'])->name('tenants.domains.store');
            Route::post('tenants/{tenant}/domains/{domain}/verify', [Admin\DomainController::class, 'verify'])->name('tenants.domains.verify');
            Route::post('tenants/{tenant}/domains/{domain}/primary', [Admin\DomainController::class, 'makePrimary'])->name('tenants.domains.primary');
            Route::delete('tenants/{tenant}/domains/{domain}', [Admin\DomainController::class, 'destroy'])->name('tenants.domains.destroy');
        });
    });
});

// ---- Gestionale del tenant (solo domini tenant) ----
Route::middleware(['tenant.host', 'noindex'])
    ->prefix(config('platform.gestionale_path'))
    ->name('gestionale.')
    ->group(function () {
        Route::middleware('guest:web')->group(function () {
            Route::get('login', [Gestionale\AuthController::class, 'create'])->name('login');
            Route::post('login', [Gestionale\AuthController::class, 'store'])->name('login.store');
            Route::get('invito/{token}', [Gestionale\InvitationController::class, 'show'])->name('invitation.show');
            Route::post('invito/{token}', [Gestionale\InvitationController::class, 'store'])
                ->middleware('throttle:10,1')->name('invitation.store');
            Route::get('password-dimenticata', [Gestionale\PasswordResetController::class, 'create'])->name('password.request');
            Route::post('password-dimenticata', [Gestionale\PasswordResetController::class, 'store'])
                ->middleware('throttle:10,1')->name('password.email');
            Route::get('reimposta-password/{token}', [Gestionale\PasswordResetController::class, 'show'])->name('password.reset');
            Route::post('reimposta-password/{token}', [Gestionale\PasswordResetController::class, 'update'])
                ->middleware('throttle:10,1')->name('password.update');
        });

        // auth.session: le sessioni diventano invalide se la password cambia (anche senza driver database).
        Route::middleware(['auth:web', 'auth.session', 'tenant.user'])->group(function () {
            Route::get('/', Gestionale\DashboardController::class)->name('dashboard');
            Route::post('logout', [Gestionale\AuthController::class, 'destroy'])->name('logout');

            Route::get('profilo', [Gestionale\ProfileController::class, 'edit'])->name('profile');
            Route::put('profilo/password', [Gestionale\ProfileController::class, 'updatePassword'])->name('profile.password');

            // I permessi sono verificati sul server per ogni azione: la visibilità dei menu non basta.
            Route::middleware('can:users.manage')->group(function () {
                Route::get('utenti', [Gestionale\UserController::class, 'index'])->name('users.index');
                Route::get('utenti/nuovo', [Gestionale\UserController::class, 'create'])->name('users.create');
                Route::post('utenti', [Gestionale\UserController::class, 'store'])->name('users.store');
                Route::get('utenti/{user}', [Gestionale\UserController::class, 'edit'])->whereNumber('user')->name('users.edit');
                Route::put('utenti/{user}', [Gestionale\UserController::class, 'update'])->whereNumber('user')->name('users.update');
                Route::post('utenti/{user}/disattiva', [Gestionale\UserController::class, 'disable'])->whereNumber('user')->name('users.disable');
                Route::post('utenti/{user}/riattiva', [Gestionale\UserController::class, 'enable'])->whereNumber('user')->name('users.enable');
                Route::post('utenti/{user}/link-accesso', [Gestionale\UserController::class, 'accessLink'])->whereNumber('user')->name('users.access-link');
            });

            Route::get('attivita', Gestionale\AuditController::class)->middleware('can:audit.view')->name('audit');

            Route::middleware('can:settings.manage')->group(function () {
                Route::get('impostazioni', [Gestionale\SettingsController::class, 'edit'])->name('settings.edit');
                Route::put('impostazioni', [Gestionale\SettingsController::class, 'update'])->name('settings.update');
            });
        });
    });
