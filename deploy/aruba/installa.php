<?php

/*
 * Installatore del rilascio per l'hosting condiviso (senza SSH).
 *
 * Il workflow di GitHub carica via FTP un solo archivio (laravel/_rilascio.zip) e poi chiama questo file
 * con il token di sistema: qui l'archivio viene estratto e la cartella dell'applicazione sostituita in blocco,
 * conservando .env e storage (foto, documenti, log). Molto più veloce e coerente che caricare ~15.000 file via FTP.
 *
 * Non usa Laravel: deve poter sostituire anche vendor/ mentre gira.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$root = __DIR__;
$app = $root.'/laravel';

function fine(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function non_trovato(): never
{
    fine(404, ['ok' => false]);
}

function rimuovi(string $path): void
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);

        return;
    }
    if (! is_dir($path)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() && ! $f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($path);
}

// Solo POST con il token di sistema (lo stesso di /_sistema/*, letto da laravel/.env).
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    non_trovato();
}
$env = @file_get_contents($app.'/.env');
if ($env === false || ! preg_match('/^SYSTEM_TOKEN=["\']?([A-Za-z0-9]+)["\']?\s*$/m', $env, $m) || strlen($m[1]) < 40) {
    non_trovato();
}
// Token nel corpo della richiesta (campo "token") oppure come Bearer: alcuni hosting non passano l'header Authorization a PHP.
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
$given = is_string($_POST['token'] ?? null) ? $_POST['token'] : (preg_match('/^Bearer\s+(\S+)$/', $auth, $g) ? $g[1] : '');
if ($given === '' || ! hash_equals($m[1], $given)) {
    non_trovato();
}

@set_time_limit(300);
@ignore_user_abort(true);

$zip = $app.'/_rilascio.zip';
if (! is_file($zip)) {
    fine(422, ['ok' => false, 'error' => 'Archivio del rilascio non trovato (laravel/_rilascio.zip).']);
}

$lockHandle = fopen($root.'/.installa.lock', 'c');
if ($lockHandle === false || ! flock($lockHandle, LOCK_EX | LOCK_NB)) {
    fine(409, ['ok' => false, 'error' => 'Installazione già in corso.']);
}

$steps = [];
$tmp = $root.'/_rilascio_tmp';
$old = $root.'/_laravel_precedente';

try {
    // 1. Estrazione in una cartella di appoggio, non raggiungibile dal web.
    rimuovi($tmp);
    rimuovi($old);
    if (! mkdir($tmp, 0755)) {
        throw new RuntimeException('Impossibile creare la cartella di appoggio.');
    }
    file_put_contents($tmp.'/.htaccess', "Require all denied\n");
    if (class_exists(ZipArchive::class)) {
        $z = new ZipArchive;
        if ($z->open($zip) !== true || ! $z->extractTo($tmp)) {
            throw new RuntimeException('Estrazione dell\'archivio non riuscita.');
        }
        $z->close();
    } else {
        (new PharData($zip))->extractTo($tmp, null, true);
    }
    if (! is_file($tmp.'/laravel/artisan') || ! is_file($tmp.'/public/index.php')) {
        throw new RuntimeException('Archivio incompleto: mancano laravel/artisan o public/index.php.');
    }
    $steps[] = 'estratto';

    // 2. Nuova applicazione: stessa configurazione e stessi dati della precedente.
    $new = $tmp.'/laravel';
    if (! copy($app.'/.env', $new.'/.env')) {
        throw new RuntimeException('Copia di .env non riuscita.');
    }
    if (is_dir($app.'/storage/app')) {
        rimuovi($new.'/storage');
        if (! rename($app.'/storage', $new.'/storage')) {
            throw new RuntimeException('Spostamento di storage non riuscito.');
        }
        $steps[] = 'storage conservato';
    }
    // Le cache compilate della versione precedente non valgono per la nuova.
    foreach (glob($new.'/bootstrap/cache/*.php') ?: [] as $f) {
        @unlink($f);
    }
    foreach (glob($new.'/storage/framework/views/*.php') ?: [] as $f) {
        @unlink($f);
    }

    // 3. Scambio delle cartelle (rename sullo stesso disco: istantaneo).
    if (! rename($app, $old)) {
        // rimette storage al suo posto prima di uscire
        if (is_dir($new.'/storage/app') && ! is_dir($app.'/storage')) {
            rename($new.'/storage', $app.'/storage');
        }
        throw new RuntimeException('Impossibile spostare la versione precedente.');
    }
    if (! rename($new, $app)) {
        rename($old, $app);
        throw new RuntimeException('Impossibile attivare la nuova versione: ripristinata la precedente.');
    }
    $steps[] = 'applicazione sostituita';

    // 4. File pubblici alla radice (index.php, .htaccess, .user.ini, build/, favicon, robots...).
    $pub = $tmp.'/public';
    foreach (new DirectoryIterator($pub) as $f) {
        if ($f->isDot()) {
            continue;
        }
        $name = $f->getFilename();
        if (in_array($name, ['laravel', '_rilascio_tmp', '_laravel_precedente'], true)) {
            continue;
        }
        $dest = $root.'/'.$name;
        if (is_dir($dest) && ! is_link($dest)) {
            rimuovi($dest);
        }
        if (! rename($f->getPathname(), $dest)) {
            throw new RuntimeException('Impossibile aggiornare '.$name.'.');
        }
    }
    $steps[] = 'file pubblici aggiornati';

    // La pagina segnaposto dell'hosting non viene cancellata: solo rinominata, così non copre il sito.
    if (is_file($root.'/index.html') && stripos((string) file_get_contents($root.'/index.html'), 'aruba') !== false) {
        rename($root.'/index.html', $root.'/index.html.segnaposto-aruba');
        $steps[] = 'pagina segnaposto di Aruba rinominata';
    }

    // 5. Pulizia.
    rimuovi($old);
    rimuovi($tmp);
    @unlink($app.'/_rilascio.zip');
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
    $steps[] = 'pulizia';
} catch (Throwable $e) {
    rimuovi($tmp);
    fine(500, ['ok' => false, 'steps' => $steps, 'error' => $e->getMessage()]);
} finally {
    flock($lockHandle, LOCK_UN);
}

fine(200, ['ok' => true, 'steps' => $steps]);
