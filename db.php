<?php
/**
 * db.php — PDO connection to the CMS content database.
 * Credentials live in config.php, which is not tracked in version control.
 */

function cms_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = __DIR__ . '/config.php';
    if (!is_file($cfg)) {
        throw new RuntimeException('Missing config.php — copy config.sample.php to config.php.');
    }
    require_once $cfg;

    foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $const) {
        if (!defined($const)) {
            throw new RuntimeException($const . ' is not defined in config.php.');
        }
    }

    $pdo = new PDO(
        sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_NAME),
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Real prepared statements, not client-side string interpolation.
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );

    return $pdo;
}
