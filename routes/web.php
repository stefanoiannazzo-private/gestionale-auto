<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Gestionale;
use App\Http\Controllers\Site;
use App\Http\Controllers\Site\RootController;
use App\Http\Middleware\HandleInertiaRequests;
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
        Route::redirect('/', '/admin/panoramica');

        // Vista di piattaforma: dati di tutti i rivenditori (sola lettura).
        Route::get('panoramica', [Admin\PlatformDataController::class, 'overview'])->name('platform.overview');
        Route::get('statistiche', Admin\PlatformStatsController::class)->name('platform.statistics');
        Route::get('veicoli', [Admin\PlatformDataController::class, 'vehicles'])->name('platform.vehicles');
        Route::get('clienti', [Admin\PlatformDataController::class, 'customers'])->name('platform.customers');
        Route::get('pratiche', [Admin\PlatformDataController::class, 'sales'])->name('platform.sales');
        Route::get('contratti', [Admin\PlatformDataController::class, 'contracts'])->name('platform.contracts');
        Route::get('fornitori', [Admin\PlatformDataController::class, 'suppliers'])->name('platform.suppliers');
        Route::get('lavorazioni', [Admin\PlatformDataController::class, 'works'])->name('platform.works');
        Route::get('utenti', [Admin\PlatformDataController::class, 'users'])->name('platform.users');
        Route::get('attivita', [Admin\PlatformDataController::class, 'audit'])->name('platform.audit');

        Route::get('tenants', [Admin\TenantController::class, 'index'])->name('tenants.index');
        Route::get('tenants/create', [Admin\TenantController::class, 'create'])->name('tenants.create');
        Route::post('tenants', [Admin\TenantController::class, 'store'])->name('tenants.store');
        Route::get('tenants/{tenant}', [Admin\TenantController::class, 'show'])->name('tenants.show');
        Route::post('tenants/{tenant}/activate', [Admin\TenantController::class, 'activate'])->name('tenants.activate');
        Route::post('tenants/{tenant}/suspend', [Admin\TenantController::class, 'suspend'])->name('tenants.suspend');
        Route::post('tenants/{tenant}/admins/{user}/invitation', [Admin\TenantController::class, 'reissueInvitation'])
            ->whereNumber('user')->name('tenants.invitation');

        Route::post('tenants/{tenant}/assistenza', [Admin\SupportController::class, 'start'])->name('tenants.support');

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
        // App installabile: accessibili anche prima dell'accesso (pagina di login installabile).
        Route::get('manifest.webmanifest', [Gestionale\PwaController::class, 'manifest'])->name('pwa.manifest');
        Route::get('sw.js', [Gestionale\PwaController::class, 'serviceWorker'])->name('pwa.sw');
        Route::get('offline', [Gestionale\PwaController::class, 'offline'])->name('pwa.offline');

        // Modalità assistente: link monouso generato dall'area superadmin.
        Route::get('assistenza/{token}', [Gestionale\SupportController::class, 'start'])
            ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:20,1')->name('support.start');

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
            // Versione pubblicata: il gestionale la confronta con quella caricata per proporre l'aggiornamento.
            Route::get('versione', fn () => response()->json(['version' => HandleInertiaRequests::assetVersion()])
                ->header('Cache-Control', 'no-store, max-age=0'))->name('version');
            Route::post('logout', [Gestionale\AuthController::class, 'destroy'])->name('logout');
            Route::post('assistenza/esci', [Gestionale\SupportController::class, 'end'])->name('support.end');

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

            Route::middleware('can:customers.manage')->group(function () {
                Route::get('clienti', [Gestionale\CustomerController::class, 'index'])->name('customers.index');
                Route::get('clienti/nuovo', [Gestionale\CustomerController::class, 'create'])->name('customers.create');
                Route::post('clienti', [Gestionale\CustomerController::class, 'store'])->name('customers.store');
                Route::get('clienti/{customer}', [Gestionale\CustomerController::class, 'show'])->whereNumber('customer')->name('customers.show');
                Route::get('clienti/{customer}/modifica', [Gestionale\CustomerController::class, 'edit'])->whereNumber('customer')->name('customers.edit');
                Route::put('clienti/{customer}', [Gestionale\CustomerController::class, 'update'])->whereNumber('customer')->name('customers.update');
                Route::get('richieste', [Gestionale\InquiryController::class, 'index'])->name('inquiries.index');
                Route::post('richieste/{inquiry}/gestita', [Gestionale\InquiryController::class, 'handle'])->whereNumber('inquiry')->name('inquiries.handle');
                Route::post('clienti/{customer}/archivia', [Gestionale\CustomerController::class, 'archive'])->whereNumber('customer')->name('customers.archive');
                Route::post('clienti/{customer}/ripristina', [Gestionale\CustomerController::class, 'restore'])->whereNumber('customer')->name('customers.restore');
            });

            Route::middleware('can:customers.manage')->prefix('agenda')->name('agenda.')->group(function () {
                Route::get('/', [Gestionale\AgendaController::class, 'index'])->name('index');
                Route::post('/', [Gestionale\AgendaController::class, 'store'])->name('store');
                Route::post('{appointment}/conferma', [Gestionale\AgendaController::class, 'confirm'])->whereNumber('appointment')->name('confirm');
                Route::post('{appointment}/rifiuta', [Gestionale\AgendaController::class, 'decline'])->whereNumber('appointment')->name('decline');
                Route::post('{appointment}/reinvia-email', [Gestionale\AgendaController::class, 'resend'])->whereNumber('appointment')->middleware('throttle:10,1')->name('resend');
                Route::middleware('can:settings.manage')->group(function () {
                    Route::put('disponibilita', [Gestionale\AgendaController::class, 'updateAvailability'])->name('availability.update');
                    Route::post('chiusure', [Gestionale\AgendaController::class, 'storeClosure'])->name('closures.store');
                    Route::delete('chiusure/{closure}', [Gestionale\AgendaController::class, 'destroyClosure'])->whereNumber('closure')->name('closures.destroy');
                });
            });

            Route::middleware('can:suppliers.manage')->group(function () {
                Route::get('fornitori', [Gestionale\SupplierController::class, 'index'])->name('suppliers.index');
                Route::get('fornitori/nuovo', [Gestionale\SupplierController::class, 'create'])->name('suppliers.create');
                Route::post('fornitori', [Gestionale\SupplierController::class, 'store'])->name('suppliers.store');
                Route::get('fornitori/{supplier}', [Gestionale\SupplierController::class, 'show'])->whereNumber('supplier')->name('suppliers.show');
                Route::get('fornitori/{supplier}/modifica', [Gestionale\SupplierController::class, 'edit'])->whereNumber('supplier')->name('suppliers.edit');
                Route::put('fornitori/{supplier}', [Gestionale\SupplierController::class, 'update'])->whereNumber('supplier')->name('suppliers.update');
                Route::post('fornitori/{supplier}/archivia', [Gestionale\SupplierController::class, 'archive'])->whereNumber('supplier')->name('suppliers.archive');
                Route::post('fornitori/{supplier}/ripristina', [Gestionale\SupplierController::class, 'restore'])->whereNumber('supplier')->name('suppliers.restore');
                Route::prefix('fornitori/{supplier}/prodotti')->name('suppliers.products.')->whereNumber(['supplier', 'product'])->scopeBindings()->group(function () {
                    Route::post('/', [Gestionale\SupplierProductController::class, 'store'])->name('store');
                    Route::put('{product}', [Gestionale\SupplierProductController::class, 'update'])->name('update');
                    Route::delete('{product}', [Gestionale\SupplierProductController::class, 'destroy'])->name('destroy');
                });
            });

            Route::middleware('can:vehicles.manage')->prefix('veicoli')->name('vehicles.')->group(function () {
                Route::get('/', [Gestionale\VehicleController::class, 'index'])->name('index');
                Route::get('nuovo', [Gestionale\VehicleController::class, 'create'])->name('create');
                Route::post('/', [Gestionale\VehicleController::class, 'store'])->name('store');

                Route::whereNumber(['stockEntry', 'photo', 'document'])->scopeBindings()->group(function () {
                    Route::get('{stockEntry}', [Gestionale\VehicleController::class, 'show'])->name('show');
                    Route::get('{stockEntry}/modifica', [Gestionale\VehicleController::class, 'edit'])->name('edit');
                    Route::put('{stockEntry}', [Gestionale\VehicleController::class, 'update'])->name('update');
                    Route::post('{stockEntry}/stato', [Gestionale\VehicleController::class, 'updateStatus'])->name('status');
                    Route::post('{stockEntry}/pronta', [Gestionale\VehicleController::class, 'markReady'])->name('ready');
                    Route::post('{stockEntry}/bozza', [Gestionale\VehicleController::class, 'markDraft'])->name('draft');
                    Route::post('{stockEntry}/archivia', [Gestionale\VehicleController::class, 'archive'])->name('archive');
                    Route::post('{stockEntry}/ripristina', [Gestionale\VehicleController::class, 'restore'])->name('restore');
                    Route::post('{stockEntry}/nuovo-ingresso', [Gestionale\VehicleController::class, 'newCycle'])->name('cycle');

                    // Stato d'uso del veicolo: modulo compilato in scheda, PDF tra i documenti.
                    Route::get('{stockEntry}/stato-uso', [Gestionale\ConditionReportController::class, 'edit'])->name('condition.edit');
                    Route::put('{stockEntry}/stato-uso', [Gestionale\ConditionReportController::class, 'update'])->name('condition.update');
                    Route::get('{stockEntry}/stato-uso/pdf', [Gestionale\ConditionReportController::class, 'pdf'])->name('condition.pdf');

                    Route::post('{stockEntry}/foto', [Gestionale\VehiclePhotoController::class, 'store'])
                        ->middleware('throttle:120,1')->name('photos.store');
                    Route::put('{stockEntry}/foto/ordine', [Gestionale\VehiclePhotoController::class, 'reorder'])->name('photos.reorder');
                    Route::post('{stockEntry}/foto/{photo}/copertina', [Gestionale\VehiclePhotoController::class, 'cover'])->name('photos.cover');
                    Route::delete('{stockEntry}/foto/{photo}', [Gestionale\VehiclePhotoController::class, 'destroy'])->name('photos.destroy');
                    Route::get('{stockEntry}/foto/{photo}/{variant}', [Gestionale\VehiclePhotoController::class, 'show'])
                        ->whereIn('variant', ['thumb', 'medium', 'large'])->name('photos.show');

                    // Lavorazioni e spese del ciclo di stock.
                    Route::middleware('can:costs.manage')->group(function () {
                        Route::get('{stockEntry}/lavorazioni/nuova', [Gestionale\WorkOrderController::class, 'create'])->name('works.create');
                        Route::post('{stockEntry}/lavorazioni', [Gestionale\WorkOrderController::class, 'store'])->name('works.store');
                        Route::get('{stockEntry}/lavorazioni/{workOrder}/modifica', [Gestionale\WorkOrderController::class, 'edit'])->whereNumber('workOrder')->name('works.edit');
                        Route::put('{stockEntry}/lavorazioni/{workOrder}', [Gestionale\WorkOrderController::class, 'update'])->whereNumber('workOrder')->name('works.update');
                        Route::delete('{stockEntry}/lavorazioni/{workOrder}', [Gestionale\WorkOrderController::class, 'destroy'])->whereNumber('workOrder')->name('works.destroy');
                        Route::get('{stockEntry}/spese/nuova', [Gestionale\CostController::class, 'create'])->name('costs.create');
                        Route::post('{stockEntry}/spese', [Gestionale\CostController::class, 'store'])->name('costs.store');
                        Route::get('{stockEntry}/spese/{cost}/modifica', [Gestionale\CostController::class, 'edit'])->whereNumber('cost')->name('costs.edit');
                        Route::put('{stockEntry}/spese/{cost}', [Gestionale\CostController::class, 'update'])->whereNumber('cost')->name('costs.update');
                        Route::delete('{stockEntry}/spese/{cost}', [Gestionale\CostController::class, 'destroy'])->whereNumber('cost')->name('costs.destroy');
                    });

                    // Documenti d'acquisto: contengono dati economici.
                    Route::middleware('can:economics.view')->group(function () {
                        Route::post('{stockEntry}/documenti', [Gestionale\VehicleDocumentController::class, 'store'])->name('documents.store');
                        Route::get('{stockEntry}/documenti/{document}', [Gestionale\VehicleDocumentController::class, 'show'])->name('documents.show');
                        Route::delete('{stockEntry}/documenti/{document}', [Gestionale\VehicleDocumentController::class, 'destroy'])->name('documents.destroy');
                    });
                });
            });

            Route::middleware('can:sales.manage')->prefix('pratiche')->name('sales.')->group(function () {
                Route::get('/', [Gestionale\SaleController::class, 'index'])->name('index');
                Route::get('nuova', [Gestionale\SaleController::class, 'create'])->name('create');
                Route::post('/', [Gestionale\SaleController::class, 'store'])->name('store');
                Route::whereNumber(['sale', 'document'])->scopeBindings()->group(function () {
                    Route::get('{sale}', [Gestionale\SaleController::class, 'show'])->name('show');
                    Route::get('{sale}/modifica', [Gestionale\SaleController::class, 'edit'])->name('edit');
                    Route::put('{sale}', [Gestionale\SaleController::class, 'update'])->name('update');
                    Route::post('{sale}/conferma', [Gestionale\SaleController::class, 'confirm'])->name('confirm');
                    Route::post('{sale}/annulla-bozza', [Gestionale\SaleController::class, 'cancelDraft'])->name('cancel-draft');
                    Route::middleware('can:sales.correct')->group(function () {
                        Route::post('{sale}/rettifica', [Gestionale\SaleController::class, 'correct'])->name('correct');
                        Route::post('{sale}/annulla', [Gestionale\SaleController::class, 'cancelConfirmed'])->name('cancel');
                        Route::delete('{sale}', [Gestionale\SaleController::class, 'destroy'])->name('destroy');
                    });
                    Route::post('{sale}/documenti', [Gestionale\SaleController::class, 'storeDocuments'])->name('documents.store');
                    Route::get('{sale}/documenti/{document}', [Gestionale\SaleController::class, 'downloadDocument'])->name('documents.show');
                    Route::delete('{sale}/documenti/{document}', [Gestionale\SaleController::class, 'destroyDocument'])->name('documents.destroy');

                    // Contratto della pratica.
                    Route::put('{sale}/contratto/voci', [Gestionale\ContractController::class, 'updateTerms'])->name('contract.terms');
                    Route::post('{sale}/contratto', [Gestionale\ContractController::class, 'generate'])->name('contract.generate');
                    Route::post('{sale}/contratto/firmato', [Gestionale\ContractController::class, 'uploadSigned'])->name('contract.signed');
                    Route::delete('{sale}/contratto/firmato', [Gestionale\ContractController::class, 'removeSigned'])->name('contract.signed.destroy');
                    Route::get('{sale}/contratto/{kind}', [Gestionale\ContractController::class, 'show'])->whereIn('kind', ['generato', 'firmato'])->name('contract.show');
                });
            });

            // Statistiche e bilancio: dati economici, solo con economics.view.
            Route::middleware('can:economics.view')->group(function () {
                Route::get('statistiche', [Gestionale\ReportController::class, 'statistics'])->name('reports.statistics');
                Route::get('bilancio', [Gestionale\ReportController::class, 'balance'])->name('reports.balance');
                Route::post('bilancio/costi', [Gestionale\ReportController::class, 'storeCost'])->name('reports.costs.store');
                Route::put('bilancio/costi/{cost}', [Gestionale\ReportController::class, 'updateCost'])->whereNumber('cost')->name('reports.costs.update');
                Route::delete('bilancio/costi/{cost}', [Gestionale\ReportController::class, 'destroyCost'])->whereNumber('cost')->name('reports.costs.destroy');
            });

            Route::middleware('can:sales.manage')->get('contratti', [Gestionale\ContractController::class, 'index'])->name('contracts.index');

            Route::middleware('can:publications.manage')->group(function () {
                Route::get('pubblicazioni', [Gestionale\PublicationController::class, 'index'])->name('publications.index');
                Route::prefix('veicoli/{stockEntry}/canali')->name('vehicles.publications.')->whereNumber(['stockEntry', 'publication'])->scopeBindings()->group(function () {
                    Route::post('/', [Gestionale\PublicationController::class, 'store'])->name('store');
                    Route::put('{publication}', [Gestionale\PublicationController::class, 'update'])->name('update');
                    Route::post('{publication}/ritira', [Gestionale\PublicationController::class, 'withdraw'])->name('withdraw');
                    Route::post('{publication}/riprova', [Gestionale\PublicationController::class, 'retry'])->name('retry');
                });
            });

            Route::middleware('can:imports.manage')->prefix('importazioni')->name('imports.')->group(function () {
                Route::get('/', [Gestionale\DocumentImportController::class, 'index'])->name('index');
                Route::post('/', [Gestionale\DocumentImportController::class, 'store'])->name('store');
                Route::whereNumber('import')->group(function () {
                    Route::get('{import}', [Gestionale\DocumentImportController::class, 'show'])->name('show');
                    Route::get('{import}/file', [Gestionale\DocumentImportController::class, 'file'])->name('file');
                    Route::post('{import}/riprova', [Gestionale\DocumentImportController::class, 'retry'])->name('retry');
                    Route::post('{import}/testo-scansione', [Gestionale\DocumentImportController::class, 'readText'])->name('read-text');
                    Route::post('{import}/conferma', [Gestionale\DocumentImportController::class, 'confirm'])->name('confirm');
                    Route::post('{import}/conferma-fattura', [Gestionale\DocumentImportController::class, 'confirmInvoice'])->name('confirm-invoice');
                    Route::post('{import}/scarta', [Gestionale\DocumentImportController::class, 'discard'])->name('discard');
                });
            });

            Route::get('lavorazioni', [Gestionale\WorkOrderController::class, 'index'])->middleware('can:costs.manage')->name('works.index');

            Route::get('attivita', Gestionale\AuditController::class)->middleware('can:audit.view')->name('audit');

            Route::middleware('can:settings.manage')->group(function () {
                Route::get('impostazioni', [Gestionale\SettingsController::class, 'edit'])->name('settings.edit');
                Route::put('impostazioni', [Gestionale\SettingsController::class, 'update'])->name('settings.update');
                Route::post('impostazioni/logo', [Gestionale\SettingsController::class, 'logo'])->name('settings.logo');
                Route::delete('impostazioni/logo', [Gestionale\SettingsController::class, 'removeLogo'])->name('settings.logo.remove');
            });
        });
    });

// ---- Sito pubblico del rivenditore (solo domini tenant; tenant sospeso → 503) ----
Route::middleware('tenant.host')->name('site.')->group(function () {
    Route::get('veicoli', [Site\SiteController::class, 'catalog'])->name('vehicles.index');
    Route::get('veicoli/{vehicle}', [Site\SiteController::class, 'vehicle'])->name('vehicles.show');
    Route::get('foto/{photo}/{variant}', [Site\SiteController::class, 'photo'])->whereNumber('photo')->whereIn('variant', ['thumb', 'medium', 'large'])->name('photo');
    Route::get('logo', [Site\SiteController::class, 'logo'])->name('logo');
    foreach (['chi-siamo', 'contatti', 'privacy', 'cookie'] as $page) {
        Route::get($page, fn () => app(Site\SiteController::class)->page($page))->name('page.'.$page);
    }
    Route::post('richieste', [Site\InquiryController::class, 'store'])->middleware('throttle:20,1')->name('inquiries.store');
    Route::post('appuntamenti', [Site\AppointmentController::class, 'store'])->middleware('throttle:20,1')->name('appointments.store');
    Route::get('sitemap.xml', [Site\SiteController::class, 'sitemap'])->name('sitemap');
    Route::get('robots.txt', [Site\SiteController::class, 'robots'])->name('robots');
});
