<?php

use App\Http\Middleware\EnsureCentralHost;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureTenantHost;
use App\Http\Middleware\EnsureTenantUser;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\NoIndex;
use App\Http\Middleware\ResolveTenantFromHost;
use App\Support\SystemErrors;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::group([], base_path('routes/system.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Prima di tutto: area e tenant dall'host. Host sconosciuti => 404.
        $middleware->prepend(ResolveTenantFromHost::class);
        $middleware->replace(TrustProxies::class, App\Http\Middleware\TrustProxies::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'central' => EnsureCentralHost::class,
            'tenant.host' => EnsureTenantHost::class,
            'tenant.user' => EnsureTenantUser::class,
            'platform.admin' => EnsurePlatformAdmin::class,
            'noindex' => NoIndex::class,
        ]);

        // Il controllo dell'area (host) deve precedere autenticazione e sessione utente.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EnsureTenantHost::class);
        $middleware->prependToPriorityList(before: EnsureTenantHost::class, prepend: EnsureCentralHost::class);

        $middleware->redirectGuestsTo(fn (Request $request) => $request->attributes->get(ResolveTenantFromHost::AREA) === 'central'
            ? route('admin.login')
            : route('gestionale.login'));

        $middleware->redirectUsersTo(fn (Request $request) => $request->attributes->get(ResolveTenantFromHost::AREA) === 'central'
            ? route('admin.tenants.index')
            : route('gestionale.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Indirizzi di sistema (hosting senza SSH): il workflow deve poter leggere la causa di un errore,
        // ma il log di GitHub può essere pubblico: niente host, utenti, nomi di database o percorsi.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('_sistema/*') || $e instanceof HttpExceptionInterface
                || $e instanceof ValidationException) {
                return null;
            }

            return response()->json(['ok' => false, 'error' => SystemErrors::describe($e)], 500);
        });
    })->create();
