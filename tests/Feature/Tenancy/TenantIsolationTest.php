<?php

namespace Tests\Feature\Tenancy;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\Tenancy\CrossTenantViolationException;
use App\Support\Tenancy\MissingTenantContextException;
use App\Support\Tenancy\TenantCache;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_queries_without_tenant_context_fail_closed(): void
    {
        $this->expectException(MissingTenantContextException::class);
        User::query()->count();
    }

    public function test_queries_are_limited_to_the_current_tenant(): void
    {
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');
        $userA = $this->makeUser($alfa, email: 'a@esempio.test');
        $userB = $this->makeUser($beta, email: 'b@esempio.test');
        $context = app(TenantContext::class);

        $context->run($alfa, function () use ($userA, $userB) {
            $this->assertSame([$userA->id], User::query()->pluck('id')->all());
            $this->assertNull(User::query()->find($userB->id));
        });
    }

    public function test_creating_a_record_for_another_tenant_is_refused(): void
    {
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');

        $this->expectException(CrossTenantViolationException::class);

        app(TenantContext::class)->run($alfa, function () use ($beta) {
            $user = new User(['name' => 'X', 'email' => 'x@esempio.test']);
            $user->tenant_id = $beta->id;
            $user->role = UserRole::Operator;
            $user->save();
        });
    }

    public function test_tenant_id_cannot_be_changed_after_creation(): void
    {
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');
        $user = $this->makeUser($alfa);

        $this->expectException(CrossTenantViolationException::class);

        app(TenantContext::class)->run($alfa, function () use ($user, $beta) {
            $user->tenant_id = $beta->id;
            $user->save();
        });
    }

    public function test_tenant_id_and_role_are_not_mass_assignable(): void
    {
        // In sviluppo/test i modelli sono "strict": il tentativo viene rifiutato esplicitamente.
        $this->expectException(MassAssignmentException::class);
        new User(['name' => 'X', 'email' => 'x@esempio.test', 'tenant_id' => 999, 'role' => 'admin', 'status' => 'active']);
    }

    public function test_context_run_restores_previous_context_even_on_exception(): void
    {
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');
        $context = app(TenantContext::class);
        $context->set($alfa);

        try {
            $context->run($beta, fn () => throw new \RuntimeException('boom'));
        } catch (\RuntimeException) {
        }

        $this->assertSame($alfa->id, $context->id());
    }

    public function test_private_storage_is_confined_to_the_tenant_folder(): void
    {
        Storage::fake('private');
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');
        $context = app(TenantContext::class);
        $storage = app(TenantStorage::class);

        $pathA = $context->run($alfa, fn () => $storage->put('acquisti/doc.pdf', 'A'));
        $this->assertSame("tenants/{$alfa->id}/acquisti/doc.pdf", $pathA);

        $context->run($beta, function () use ($storage, $pathA) {
            $this->assertFalse($storage->exists('acquisti/doc.pdf'));
            $this->assertFalse($storage->owns($pathA));
        });

        $context->run($alfa, fn () => $this->assertTrue($storage->owns($pathA)));

        foreach (['../1/x.pdf', 'a/../../x', '/etc/passwd', "a\0b", '', '..\\x'] as $bad) {
            try {
                $context->run($beta, fn () => $storage->path($bad));
                $this->fail("Percorso accettato: {$bad}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        // Nessuna directory privata è sotto public/.
        $this->assertStringNotContainsString(public_path(), Storage::disk('private')->path(''));
    }

    public function test_private_storage_requires_tenant_context(): void
    {
        $this->expectException(MissingTenantContextException::class);
        app(TenantStorage::class)->path('x.pdf');
    }

    public function test_cache_keys_are_prefixed_by_tenant(): void
    {
        $alfa = $this->makeTenant('alfa');
        $beta = $this->makeTenant('beta');
        $context = app(TenantContext::class);
        $cache = app(TenantCache::class);

        $context->run($alfa, fn () => $cache->put('catalogo', 'dati alfa', 60));

        $context->run($beta, fn () => $this->assertNull($cache->get('catalogo')));
        $context->run($alfa, fn () => $this->assertSame('dati alfa', $cache->get('catalogo')));
    }
}
