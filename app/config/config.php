<?php
/**
 * Konfigurasi Database Amazon RDS (MySQL)
 * Nilai konfigurasi dibaca secara berurutan dari:
 * 1. Environment variables OS / Apache
 * 2. File /var/www/.env atau .env di folder induk/aplikasi
 * 3. Nilai fallback di bawah ini (dapat diedit langsung saat lab)
 */

if (!defined('APP_RUNNING')) {
    http_response_code(403);
    exit('Direct access not allowed.');
}

function loadEnvFile(array $paths): void
{
    foreach ($paths as $path) {
        if (!is_readable($path)) {
            continue;
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            continue;
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value, " \t\n\r\0\x0B\"'");
            if ($key !== '' && getenv($key) === false) {
                putenv("$key=$value");
                $_ENV[$key] = $value;
            }
        }
        break;
    }
}

loadEnvFile([
    '/var/www/.env',
    dirname(__DIR__, 2) . '/.env',
    dirname(__DIR__) . '/.env',
]);

function envVal(string $key, string $default = ''): string
{
    $val = getenv($key);
    return ($val !== false && $val !== '') ? $val : $default;
}

define('DB_HOST', envVal('DB_HOST', 'localhost'));
define('DB_PORT', envVal('DB_PORT', '3306'));
define('DB_NAME', envVal('DB_NAME', 'db_mlbb'));
define('DB_USER', envVal('DB_USER', 'admin'));
define('DB_PASS', envVal('DB_PASS', ''));
define('MAX_TEAMS', (int) envVal('MAX_TEAMS', '32'));

