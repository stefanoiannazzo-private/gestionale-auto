<?php

// Scrive su stdout il file .env di produzione per l'hosting condiviso, leggendo i segreti dalle variabili d'ambiente
// (le imposta il workflow deploy-aruba dai segreti di GitHub). Non stampa mai nulla nel log del workflow.

$domain = getenv('DOMAIN') ?: 'davidegallogarage.it';
$mailUser = getenv('MAIL_USERNAME') ?: 'noreply@'.$domain;
// Indirizzo effettivo del sito (Aruba reindirizza il dominio su www.): ci passano asset e area superadmin.
$siteUrl = rtrim(getenv('ASSET_URL') ?: 'https://www.'.$domain, '/');
$siteHost = (string) parse_url($siteUrl, PHP_URL_HOST);
// Area superadmin su <sito>/admin; un host dedicato (CENTRAL_HOST) resta possibile se ha un certificato.
$central = (string) getenv('CENTRAL_HOST');
$mailPassword = (string) getenv('MAIL_PASSWORD');

$values = [
    'APP_NAME' => 'Gestionale Auto',
    'APP_ENV' => 'production',
    'APP_KEY' => getenv('APP_KEY'),
    'APP_DEBUG' => 'false',
    'APP_URL' => $central !== '' ? 'https://'.$central : $siteUrl,
    'ASSET_URL' => $siteUrl,
    'APP_LOCALE' => 'it',
    'APP_FALLBACK_LOCALE' => 'it',
    'LOG_CHANNEL' => 'daily',
    'LOG_LEVEL' => 'warning',
    'DB_CONNECTION' => 'mysql',
    'DB_HOST' => getenv('DB_HOST'),
    'DB_PORT' => getenv('DB_PORT') ?: '3306',
    'DB_DATABASE' => getenv('DB_DATABASE'),
    'DB_USERNAME' => getenv('DB_USERNAME'),
    'DB_PASSWORD' => getenv('DB_PASSWORD'),
    'SESSION_DRIVER' => 'database',
    'SESSION_LIFETIME' => '120',
    'SESSION_ENCRYPT' => 'true',
    'SESSION_SECURE_COOKIE' => 'true',
    'SESSION_DOMAIN' => '',
    // Hosting condiviso: nessun processo sempre attivo, i lavori girano subito nella richiesta.
    'QUEUE_CONNECTION' => 'sync',
    'CACHE_STORE' => 'database',
    'FILESYSTEM_DISK' => 'local',
    'MAIL_MAILER' => $mailPassword !== '' ? 'smtp' : 'log',
    'MAIL_SCHEME' => 'smtps',
    'MAIL_HOST' => 'smtps.aruba.it',
    'MAIL_PORT' => '465',
    'MAIL_USERNAME' => $mailUser,
    'MAIL_PASSWORD' => $mailPassword,
    'MAIL_FROM_ADDRESS' => $mailUser,
    'MAIL_FROM_NAME' => 'Gestionale Auto',
    'PLATFORM_CENTRAL_HOSTS' => $central,
    'PLATFORM_ADMIN_PATH_HOSTS' => $siteHost,
    'PLATFORM_BASE_DOMAIN' => $domain,
    'PLATFORM_GESTIONALE_PATH' => 'gestionale',
    'TRUSTED_PROXIES' => (string) getenv('TRUSTED_PROXIES'),
    'SYSTEM_TOKEN' => getenv('SYSTEM_TOKEN'),
];

foreach ($values as $key => $value) {
    $value = (string) $value;
    if ($value === '') {
        echo "{$key}=\n";
    } elseif (! str_contains($value, "'")) {
        // Tra apici singoli il valore è letterale: nessuna interpolazione di $ o \.
        echo "{$key}='{$value}'\n";
    } else {
        echo $key.'="'.addcslashes($value, '\\"$').'"'."\n";
    }
}
