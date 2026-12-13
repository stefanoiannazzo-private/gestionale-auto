<?php

namespace App\Providers;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: azzerato a ogni richiesta e a ogni job del worker.
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Difesa in profondità per i worker: nessun contesto tenant sopravvive tra due job.
        $clear = fn () => $this->app->make(TenantContext::class)->clear();
        Event::listen(JobProcessing::class, $clear);
        Event::listen(JobProcessed::class, $clear);
        Event::listen(JobExceptionOccurred::class, $clear);
    }
}
