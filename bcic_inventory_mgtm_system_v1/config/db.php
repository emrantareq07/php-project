<?php
// config/db.php
session_start();

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('MASTER_DB', 'bcic_master_db');

function getMasterPDO(): PDO {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . MASTER_DB . ";charset=utf8mb4";
    return new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function getFactoryPDO(?string $overrideDbName = null): PDO {
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit;
    }

    // Normal 'user' is strictly locked to their own session db_name
    $targetDb = $_SESSION['db_name'];

    // Only 'admin' or 'sadmin' can switch target database for reporting/inspection
    if ($overrideDbName !== null && in_array($_SESSION['role'], ['admin', 'sadmin'], true)) {
        // Whitelist validation against factories table to prevent SQL injection
        $master = getMasterPDO();
        $stmt = $master->prepare("SELECT db_name FROM factories WHERE db_name = ? AND is_active = 1");
        $stmt->execute([$overrideDbName]);
        if ($stmt->fetch()) {
            $targetDb = $overrideDbName;
        }
    }

    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . $targetDb . ";charset=utf8mb4";
    return new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}