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

/**
 * Page keys the CMS is allowed to store. Single source of truth: cms-save.php,
 * revisions.php and migrate.php all read this, so the list cannot drift between
 * them. (It previously did — 'footer' was editable in the admin panel but
 * missing from cms-save.php, so saving the Footer page always failed.)
 */
function cms_pages(): array
{
    return [
        'index',
        'about',
        'good-governance',
        'accreditation-taskforce',
        'exhibit',
        'certificate',
        'bsme-program',     'bsme-compliance',
        'bsee-program',     'bsee-compliance',
        'bsece-program',    'bsece-compliance',
        'bseden-program',   'bseden-compliance',
        'bsba-hrm-program', 'bsba-hrm-compliance',
        'footer',
    ];
}

/**
 * Refreshes data/<page>.json after a committed write. This mirror is what
 * cms_load() falls back to when the database is unreachable, and doubles as a
 * human-readable backup. Best effort by design: the database is already the
 * source of truth, so a failure here must not turn a saved change into an error.
 */
function cms_write_mirror(string $page, array $data): bool
{
    $filePath = __DIR__ . '/data/' . $page . '.json';
    $tmpPath  = $filePath . '.tmp';
    $pretty   = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if ($pretty === false || file_put_contents($tmpPath, $pretty) === false) {
        @unlink($tmpPath);
        error_log('cms_write_mirror: could not write mirror for ' . $page);
        return false;
    }

    if (!@rename($tmpPath, $filePath)) {
        @unlink($tmpPath);
        error_log('cms_write_mirror: could not replace mirror for ' . $page);
        return false;
    }

    return true;
}
