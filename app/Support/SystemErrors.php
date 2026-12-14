<?php

namespace App\Support;

use PDOException;
use Throwable;

/** Descrizione di un errore per gli indirizzi di sistema, senza dati di configurazione o percorsi. */
final class SystemErrors
{
    public static function describe(Throwable $e): string
    {
        $pdo = $e instanceof PDOException ? $e : ($e->getPrevious() instanceof PDOException ? $e->getPrevious() : null);
        if ($pdo !== null) {
            $driverCode = (int) ($pdo->errorInfo[1] ?? 0);
            $hint = match ($driverCode) {
                1045 => 'utente o password del database errati (segreti DB_USERNAME / DB_PASSWORD)',
                1044, 1142 => 'l\'utente non ha i permessi sul database (segreto DB_DATABASE)',
                1049 => 'il database indicato non esiste (segreto DB_DATABASE)',
                2002, 2005, 2006 => 'server del database non raggiungibile (segreto DB_HOST)',
                default => null,
            };

            return 'Database: '.($hint ?? 'errore SQLSTATE '.$pdo->getCode().' / '.$driverCode.' — '.self::clean($pdo->getMessage()));
        }

        return class_basename($e).': '.self::clean($e->getMessage());
    }

    private static function clean(string $message): string
    {
        $secrets = array_filter([
            (string) config('database.connections.mysql.host'),
            (string) config('database.connections.mysql.username'),
            (string) config('database.connections.mysql.database'),
            (string) config('database.connections.mysql.password'),
            base_path(),
        ], fn ($v) => strlen($v) >= 3);
        $message = str_replace($secrets, '***', $message);
        // niente SQL completo né indirizzi IP
        $message = preg_replace('/\(Connection: .*$/s', '', $message) ?? $message;
        $message = preg_replace('/\b\d{1,3}(\.\d{1,3}){3}\b/', '***', $message) ?? $message;

        return mb_substr(trim($message), 0, 300);
    }
}
