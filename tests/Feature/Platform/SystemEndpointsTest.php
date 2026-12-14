<?php

namespace Tests\Feature\Platform;

use App\Models\PlatformAdmin;
use App\Support\SystemErrors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Operazioni di sistema per hosting senza SSH: invisibili senza chiave, mai con dati sensibili. */
class SystemEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'chiave-di-prova-lunga-almeno-quaranta-caratteri-1234567890';

    private function sys(string $path, array $data = [], ?string $token = self::TOKEN, string $host = 'sconosciuto.test')
    {
        return $this->withHeaders($token ? ['Authorization' => 'Bearer '.$token] : [])->postJson("http://{$host}/_sistema/{$path}", $data);
    }

    public function test_endpoints_do_not_exist_without_a_configured_strong_token(): void
    {
        config(['platform.system_token' => '']);
        $this->sys('attivita')->assertNotFound();
        config(['platform.system_token' => 'corta']);
        $this->sys('attivita', [], 'corta')->assertNotFound();

        config(['platform.system_token' => self::TOKEN]);
        $this->sys('attivita', [], null)->assertNotFound();
        $this->sys('attivita', [], self::TOKEN.'x')->assertNotFound();
        $this->sys('aggiorna', [], 'sbagliata')->assertNotFound();
        $this->sys('primo-superadmin', [], 'sbagliata')->assertNotFound();
        $this->get('http://sconosciuto.test/_sistema/attivita')->assertStatus(405);
    }

    public function test_tick_runs_on_any_host_before_any_tenant_exists(): void
    {
        config(['platform.system_token' => self::TOKEN]);
        $this->sys('attivita')->assertOk()->assertJson(['ok' => true, 'outbox' => ['processed' => 0, 'failed' => 0]]);
    }

    public function test_first_superadmin_is_created_once_with_a_strong_password(): void
    {
        config(['platform.system_token' => self::TOKEN]);
        $this->sys('primo-superadmin', ['email' => 'ops@esempio.test', 'name' => 'Ops', 'password' => 'debole'])->assertStatus(422);
        $this->sys('primo-superadmin', ['email' => 'Ops@Esempio.test', 'name' => 'Ops', 'password' => 'Password-Robusta-2026'])
            ->assertOk()->assertExactJson(['ok' => true, 'email' => 'ops@esempio.test']);
        $this->assertSame(1, PlatformAdmin::query()->count());

        $this->sys('primo-superadmin', ['email' => 'altro@esempio.test', 'name' => 'Altro', 'password' => 'Password-Robusta-2026'])->assertStatus(409);
        $this->assertSame(1, PlatformAdmin::query()->count());
    }

    public function test_token_can_travel_in_the_request_body(): void
    {
        config(['platform.system_token' => self::TOKEN]);
        $this->postJson('http://sconosciuto.test/_sistema/attivita', ['token' => self::TOKEN])->assertOk();
        $this->postJson('http://sconosciuto.test/_sistema/attivita', ['token' => 'sbagliata'])->assertNotFound();
    }

    public function test_system_errors_are_described_without_configuration_data(): void
    {
        config(['database.connections.mysql.host' => 'db-segreto.esempio.test', 'database.connections.mysql.username' => 'utente_segreto']);
        $pdo = new \PDOException("SQLSTATE[HY000] [1045] Access denied for user 'utente_segreto'@'10.1.2.3'");
        $pdo->errorInfo = ['HY000', 1045, 'Access denied'];
        $this->assertSame('Database: utente o password del database errati (segreti DB_USERNAME / DB_PASSWORD)', SystemErrors::describe($pdo));

        $other = SystemErrors::describe(new \RuntimeException('Errore su db-segreto.esempio.test da 10.1.2.3 in '.base_path('x.php')));
        $this->assertStringNotContainsString('db-segreto', $other);
        $this->assertStringNotContainsString('10.1.2.3', $other);
        $this->assertStringNotContainsString(base_path(), $other);
    }

    public function test_recent_errors_are_listed_without_configuration_data(): void
    {
        config(['platform.system_token' => self::TOKEN, 'database.connections.mysql.host' => 'db-segreto.esempio.test']);
        $log = storage_path('logs/test-ultimi-errori.log');
        file_put_contents($log, "[2026-12-14 10:00:00] production.ERROR: Connessione a db-segreto.esempio.test fallita {\"exception\":\"x\"}\n");
        touch($log, time() + 60);
        try {
            $errors = $this->sys('ultimi-errori')->assertOk()->json('errors');
            $this->assertStringContainsString('Connessione a *** fallita', $errors[0]);
            $this->assertStringNotContainsString('db-segreto', implode(' ', $errors));
        } finally {
            unlink($log);
        }
        $this->sys('ultimi-errori', [], 'sbagliata')->assertNotFound();
    }
}
