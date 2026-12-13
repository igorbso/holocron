<?php
declare(strict_types=1);

define('HOLOCRON_ROOT', dirname(__DIR__));
define('HOLOCRON_STORAGE', HOLOCRON_ROOT . '/storage/uploads');

function load_env(string $path): array {
    $vars = [];
    if (!is_file($path)) {
        return $vars;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));
        $vars[$key] = $val;
    }
    return $vars;
}

$env = load_env(HOLOCRON_ROOT . '/.env');
date_default_timezone_set($env['APP_TZ'] ?? 'America/Sao_Paulo');

define('DB_HOST', $env['DB_HOST'] ?? '127.0.0.1');
define('DB_NAME', $env['DB_NAME'] ?? 'holocron_db');
define('DB_USER', $env['DB_USER'] ?? 'holocron_user');
define('DB_PASS', $env['DB_PASS'] ?? '');
