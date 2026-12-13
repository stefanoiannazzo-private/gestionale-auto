<?php

namespace Tests\Feature\Tenancy;

use App\Enums\TenantStatus;
use App\Support\Tenancy\MissingTenantContextException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PlainJob;
use Tests\Fixtures\RecordTenantJob;
use Tests\TestCase;

/**
 * Criterio di accettazione Fase 1: job consecutivi su due tenant, eseguiti dallo stesso
 * worker, non si passano il contesto.
 */
class JobTenantContextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database']);
        RecordTenantJob::$seen = [];
        PlainJob::$seen = [];
    }

    public function test_consecutive_jobs_of_two_tenants_do_not_share_context(): void
    {
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');
        $this->makeUser($alfa, email: 'a@esempio.test');
        $this->makeUser($beta, email: 'b@esempio.test');
        $context = app(TenantContext::class);

        $context->run($alfa, fn () => RecordTenantJob::dispatch('primo-alfa'));
        $context->run($beta, fn () => RecordTenantJob::dispatch('secondo-beta'));
        PlainJob::dispatch();
        $context->run($alfa, fn () => RecordTenantJob::dispatch('terzo-alfa'));

        $this->assertFalse($context->has());
        $this->assertSame(4, DB::table('jobs')->count());

        // Un solo worker esegue i job in sequenza nello stesso processo.
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--tries' => 1]);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());

        $this->assertSame([
            ['label' => 'primo-alfa', 'captured' => $alfa->id, 'context' => $alfa->id, 'emails' => ['a@esempio.test']],
            ['label' => 'secondo-beta', 'captured' => $beta->id, 'context' => $beta->id, 'emails' => ['b@esempio.test']],
            ['label' => 'terzo-alfa', 'captured' => $alfa->id, 'context' => $alfa->id, 'emails' => ['a@esempio.test']],
        ], RecordTenantJob::$seen);

        // Il job senza tenant, eseguito dopo un job di beta, non vede alcun contesto e fallisce chiuso.
        $this->assertSame([['context' => null, 'failed_closed' => true]], PlainJob::$seen);
        $this->assertFalse($context->has());
    }

    public function test_tenant_job_cannot_be_created_without_context(): void
    {
        $this->expectException(MissingTenantContextException::class);
        new RecordTenantJob('senza-contesto');
    }

    public function test_jobs_of_a_suspended_tenant_are_postponed_not_executed(): void
    {
        $alfa = $this->makeTenant('alfa');
        app(TenantContext::class)->run($alfa, fn () => RecordTenantJob::dispatch('sospeso'));

        $alfa->status = TenantStatus::Suspended;
        $alfa->save();

        Artisan::call('queue:work', ['--once' => true, '--sleep' => 0, '--tries' => 3]);

        $this->assertSame([], RecordTenantJob::$seen);
        $job = DB::table('jobs')->first();
        $this->assertNotNull($job, 'Il job deve restare in coda');
        $this->assertGreaterThan(now()->addMinutes(30)->getTimestamp(), $job->available_at);
    }
}
