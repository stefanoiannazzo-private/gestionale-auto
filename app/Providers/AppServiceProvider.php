<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\User;
use App\Services\Imports\Ocr\NullOcr;
use App\Services\Imports\Ocr\OcrEngine;
use App\Services\Imports\Ocr\TesseractOcr;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: azzerato a ogni richiesta e a ogni job del worker.
        $this->app->scoped(TenantContext::class);

        // OCR delle scansioni: adattatore scelto da configurazione, predefinito «none».
        $this->app->bind(OcrEngine::class, fn () => match (config('imports.ocr.driver')) {
            'tesseract' => new TesseractOcr,
            default => new NullOcr,
        });
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Un gate per ogni permesso del catalogo (es. "users.manage"), valutato sull'utente del tenant.
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn ($user) => $user instanceof User && $user->hasPermission($permission));
        }

        // Difesa in profondità per i worker: nessun contesto tenant sopravvive tra due job.
        // Un job "sync" gira dentro il chiamante: parte senza contesto e, finito, ripristina
        // quello del chiamante, che altrimenti resterebbe azzerato a metà operazione.
        $suspended = [];
        Event::listen(JobProcessing::class, function (JobProcessing $e) use (&$suspended) {
            $context = $this->app->make(TenantContext::class);
            if ($e->connectionName === 'sync') {
                $suspended[] = $context->get();
            }
            $context->clear();
        });
        $restore = function (JobProcessed|JobExceptionOccurred $e) use (&$suspended) {
            $context = $this->app->make(TenantContext::class);
            $context->clear();
            if ($e->connectionName === 'sync' && $suspended !== []) {
                $previous = array_pop($suspended);
                if ($previous !== null) {
                    $context->set($previous);
                }
            }
        };
        Event::listen(JobProcessed::class, $restore);
        Event::listen(JobExceptionOccurred::class, $restore);
    }
}
