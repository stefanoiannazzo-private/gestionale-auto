<?php

namespace App\Http\Controllers;

use App\Models\PlatformAdmin;
use App\Services\Audit\AuditLogger;
use App\Services\Outbox\OutboxDispatcher;
use App\Support\SystemErrors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Throwable;

/**
 * Operazioni di sistema per hosting senza SSH (es. Aruba Hosting Linux), chiamate dal rilascio
 * su GitHub e dal suo cron. Richiedono SYSTEM_TOKEN nell'header Authorization: Bearer;
 * senza chiave configurata o con chiave errata rispondono 404. Le risposte non contengono segreti.
 */
class SystemController extends Controller
{
    /** Dopo il caricamento dei file: migrazioni, cache di configurazione/rotte/viste, diagnosi. */
    public function update(Request $request): JsonResponse
    {
        $this->authorizeToken($request);

        $steps = [];
        // Al primo rilascio la tabella della cache non esiste ancora: niente blocco finché non c'è.
        $lock = Schema::hasTable(config('cache.stores.database.lock_table', 'cache_locks')) ? Cache::lock('system:update', 600) : null;
        if ($lock !== null && ! $lock->get()) {
            return response()->json(['ok' => false, 'error' => 'Aggiornamento già in corso.'], 409);
        }
        try {
            foreach ([['config:clear', []], ['route:clear', []], ['view:clear', []], ['migrate', ['--force' => true]], ['config:cache', []], ['route:cache', []], ['view:cache', []]] as [$command, $args]) {
                $code = Artisan::call($command, $args);
                $steps[] = ['command' => $command, 'ok' => $code === 0];
                if ($code !== 0) {
                    return response()->json(['ok' => false, 'steps' => $steps, 'output' => mb_substr(Artisan::output(), 0, 2000)], 500);
                }
            }
        } catch (Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'steps' => $steps, 'error' => class_basename($e).': '.mb_substr($e->getMessage(), 0, 300)], 500);
        } finally {
            $lock?->release();
        }

        return response()->json(['ok' => true, 'steps' => $steps, 'diagnosis' => $this->diagnosis()]);
    }

    /** Attività periodiche (al posto del cron): eventi outbox in sospeso o da ritentare. */
    public function tick(Request $request, OutboxDispatcher $outbox): JsonResponse
    {
        $this->authorizeToken($request);

        $lock = Cache::lock('system:tick', 120);
        if (! $lock->get()) {
            return response()->json(['ok' => true, 'skipped' => 'già in esecuzione']);
        }
        try {
            $result = $outbox->dispatch();
            if (config('queue.default') !== 'sync') {
                Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 40, '--tries' => 3]);
            }
        } finally {
            $lock->release();
        }

        return response()->json(['ok' => true, 'outbox' => $result]);
    }

    /** Ultimi errori dei log, ripuliti da host, utenti, percorsi e IP (i log di GitHub possono essere pubblici). */
    public function recentErrors(Request $request): JsonResponse
    {
        $this->authorizeToken($request);

        return response()->json(['ok' => true, 'errors' => SystemErrors::recent()]);
    }

    /** Primo superadmin, solo se non ne esiste ancora nessuno. La password arriva da un segreto di GitHub. */
    public function bootstrapSuperadmin(Request $request, AuditLogger $audit): JsonResponse
    {
        $this->authorizeToken($request);

        if (PlatformAdmin::query()->exists()) {
            return response()->json(['ok' => false, 'error' => 'Esiste già un superadmin: usa l\'area admin.'], 409);
        }
        $data = Validator::make($request->only('email', 'name', 'password'), [
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', Password::min(14)->letters()->mixedCase()->numbers()],
        ])->validate();

        $admin = new PlatformAdmin(['name' => $data['name'], 'email' => strtolower($data['email']), 'password' => $data['password']]);
        $admin->save();
        $audit->log('platform.superadmin_created', $admin, ['email' => $admin->email, 'via' => 'system']);

        return response()->json(['ok' => true, 'email' => $admin->email]);
    }

    /**
     * Prova di collegamento alla casella SMTP: EHLO e autenticazione, nessun messaggio inviato.
     * Restituisce la configurazione (senza password) e il dialogo con il server, con le credenziali oscurate.
     */
    public function smtpCheck(Request $request): JsonResponse
    {
        $this->authorizeToken($request);
        $cfg = config('mail.mailers.smtp');
        $info = [
            'mailer' => config('mail.default'),
            'host' => $cfg['host'] ?? null,
            'port' => $cfg['port'] ?? null,
            'scheme' => $cfg['scheme'] ?? null,
            'username' => $cfg['username'] ?? null,
            'password_length' => strlen((string) ($cfg['password'] ?? '')),
            'from' => config('mail.from.address'),
            'ehlo' => $cfg['local_domain'] ?? null,
        ];
        $variants = [
            'configurata' => $cfg,
            'smtps.aruba.it:465 ssl' => array_merge($cfg, ['host' => 'smtps.aruba.it', 'port' => 465, 'scheme' => 'smtps']),
            'smtp.aruba.it:465 ssl' => array_merge($cfg, ['host' => 'smtp.aruba.it', 'port' => 465, 'scheme' => 'smtps']),
            'smtps.aruba.it:587 starttls' => array_merge($cfg, ['host' => 'smtps.aruba.it', 'port' => 587, 'scheme' => 'smtp']),
            'smtp.aruba.it:587 starttls' => array_merge($cfg, ['host' => 'smtp.aruba.it', 'port' => 587, 'scheme' => 'smtp']),
            'smtp.aruba.it:25' => array_merge($cfg, ['host' => 'smtp.aruba.it', 'port' => 25, 'scheme' => 'smtp']),
            'localhost:25' => array_merge($cfg, ['host' => '127.0.0.1', 'port' => 25, 'scheme' => 'smtp', 'username' => null, 'password' => null]),
        ];
        $results = [];
        foreach ($variants as $name => $c) {
            $results[$name] = $this->trySmtp($c);
        }
        $probes = [];
        foreach (['smtps.aruba.it:465', 'smtp.aruba.it:465', 'smtps.aruba.it:587', 'smtp.aruba.it:587', 'smtp.aruba.it:25', '127.0.0.1:25'] as $hp) {
            [$h, $port] = explode(':', $hp);
            $errno = 0;
            $err = '';
            $fp = @fsockopen($h, (int) $port, $errno, $err, 5);
            if ($fp) {
                stream_set_timeout($fp, 5);
                $banner = trim((string) fgets($fp, 512));
                fclose($fp);
                $probes[$hp] = 'aperta'.($banner !== '' ? ': '.mb_substr($banner, 0, 120) : ' (nessun saluto in chiaro)');
            } else {
                $probes[$hp] = "chiusa ({$errno} {$err})";
            }
        }

        return response()->json([
            'ok' => collect($results)->contains(fn ($r) => $r['ok']),
            'config' => $info,
            'mail_function' => function_exists('mail') && ! in_array('mail', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true),
            'sendmail_path' => ini_get('sendmail_path'),
            'openssl' => OPENSSL_VERSION_TEXT,
            'porte' => $probes,
            'prove' => $results,
        ]);
    }

    /** @return array{ok: bool, errors?: list<string>, dialog: list<string>} */
    private function trySmtp(array $cfg): array
    {
        try {
            $transport = app('mail.manager')->createSymfonyTransport(array_merge($cfg, ['timeout' => 8]));
            $transport->start();
            $debug = method_exists($transport, 'getStream') ? $transport->getStream()->getDebug() : '';
            $transport->stop();

            return ['ok' => true, 'dialog' => self::redact($debug)];
        } catch (Throwable $e) {
            $chain = [];
            for ($x = $e; $x !== null; $x = $x->getPrevious()) {
                $chain[] = class_basename($x).': '.$x->getMessage();
            }

            return ['ok' => false, 'errors' => $chain, 'dialog' => self::redact(method_exists($e, 'getDebug') ? $e->getDebug() : '')];
        }
    }

    /**
     * Oscura tutto ciò che il client invia dopo AUTH (utente e password in base64), con o senza
     * il prefisso dell'orario che Symfony aggiunge a ogni riga.
     */
    private static function redact(string $debug): array
    {
        $afterAuth = false;
        $out = [];
        foreach (preg_split('/\R/', $debug) ?: [] as $line) {
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(\[[^\]]*\]\s*)?>\s*(.*)$/', $line, $m)) {
                if (preg_match('/^AUTH\b/i', $m[2])) {
                    $afterAuth = true;
                    $line = ($m[1] ?? '').'> AUTH [oscurato]';
                } elseif ($afterAuth) {
                    $line = ($m[1] ?? '').'> [credenziali oscurate]';
                }
            } elseif (preg_match('/^(\[[^\]]*\]\s*)?<\s*(235|5\d\d)/', $line)) {
                $afterAuth = false;
            }
            $out[] = $line;
        }

        return $out;
    }

    private function authorizeToken(Request $request): void
    {
        $expected = (string) config('platform.system_token');
        // Bearer oppure campo "token" nel corpo: alcuni hosting condivisi non passano l'header Authorization a PHP.
        $given = (string) ($request->bearerToken() ?: $request->input('token', ''));
        abort_if(strlen($expected) < 40 || ! hash_equals($expected, $given), 404);
    }

    /** @return array<string, mixed> */
    private function diagnosis(): array
    {
        $db = DB::connection();

        return [
            'php' => PHP_VERSION,
            'extensions' => collect(['pdo_mysql', 'mbstring', 'intl', 'fileinfo', 'gd', 'openssl', 'zip'])
                ->mapWithKeys(fn ($e) => [$e => extension_loaded($e)])->all(),
            'gd_webp' => function_exists('imagewebp'),
            'database' => $db->getDriverName().' '.$db->scalar('select version()'),
            'storage_writable' => is_writable(storage_path('app/private')) && is_writable(storage_path('framework')),
            'queue' => config('queue.default'),
            'limits' => collect(['upload_max_filesize', 'post_max_size', 'max_file_uploads', 'memory_limit', 'max_execution_time'])
                ->mapWithKeys(fn ($k) => [$k => ini_get($k)])->all(),
            'debug' => (bool) config('app.debug'),
            // Se false con il sito in https, l'hosting passa da un proxy: impostare TRUSTED_PROXIES.
            'https_detected' => request()->isSecure(),
        ];
    }
}
