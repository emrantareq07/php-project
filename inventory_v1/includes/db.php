<?php
// STEP 1: PDO connection (singleton)
function config(?string $key = null) {
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/../config/config.php';
        date_default_timezone_set($cfg['timezone']);
    }
    return $key ? ($cfg[$key] ?? null) : $cfg;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s',
            config('db_host'), config('db_name'), config('db_charset'));
        $pdo = new PDO($dsn, config('db_user'), config('db_pass'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        // make MySQL's clock (NOW(), created_at ...) use the same time zone as PHP, so "today" means the same everywhere
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}
