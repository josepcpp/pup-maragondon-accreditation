<?php
/**
 * migrate.php — imports data/*.json into the content database.
 *
 * Usage:
 *   php migrate.php            import pages that are not in the database yet
 *   php migrate.php --force    re-import every page, overwriting the database
 *   php migrate.php --status   show what is in the database vs on disk
 *
 * The schema must exist first (see schema.sql):
 *   mysql -u root pup_maragondon < schema.sql
 *
 * Safe to re-run: without --force it skips pages that already exist, so it will
 * not clobber edits made through the admin panel after the first import.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}

require_once __DIR__ . '/db.php';

$force  = in_array('--force', $argv, true);
$status = in_array('--status', $argv, true);

// The same whitelist cms-save.php enforces.
$pages = [
    'index', 'about', 'good-governance', 'accreditation-taskforce', 'exhibit',
    'certificate',
    'bsme-program',    'bsme-compliance',
    'bsee-program',    'bsee-compliance',
    'bsece-program',   'bsece-compliance',
    'bseden-program',  'bseden-compliance',
    'bsba-hrm-program', 'bsba-hrm-compliance',
    'footer',
];

try {
    $pdo = cms_db();
} catch (Throwable $e) {
    fwrite(STDERR, "Database connection failed: " . $e->getMessage() . "\n");
    exit(1);
}

$have = $pdo->query("SHOW TABLES LIKE 'pages'")->fetchColumn();
if (!$have) {
    fwrite(STDERR, "Table 'pages' does not exist. Create the schema first:\n");
    fwrite(STDERR, "  mysql -u root " . DB_NAME . " < schema.sql\n");
    exit(1);
}

if ($status) {
    printf("%-28s %-10s %-9s %s\n", 'PAGE', 'IN DB', 'VERSION', 'UPDATED');
    foreach ($pages as $key) {
        $st = $pdo->prepare('SELECT version, updated_at FROM pages WHERE page_key = ?');
        $st->execute([$key]);
        $row = $st->fetch();
        printf(
            "%-28s %-10s %-9s %s\n",
            $key,
            $row ? 'yes' : 'no',
            $row ? $row['version'] : '-',
            $row ? $row['updated_at'] : '-'
        );
    }
    exit(0);
}

$imported = $skipped = $missing = 0;

foreach ($pages as $key) {
    $file = __DIR__ . '/data/' . $key . '.json';

    if (!is_file($file)) {
        echo "  missing file, skipped: data/$key.json\n";
        $missing++;
        continue;
    }

    $raw     = file_get_contents($file);
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        fwrite(STDERR, "  INVALID JSON, skipped: data/$key.json\n");
        $missing++;
        continue;
    }

    // Re-encode so what lands in the database is canonical, not whitespace from
    // whatever last wrote the file.
    $json = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $st = $pdo->prepare('SELECT version FROM pages WHERE page_key = ?');
    $st->execute([$key]);
    $existing = $st->fetchColumn();

    if ($existing !== false && !$force) {
        echo "  already present, skipped: $key (version $existing)\n";
        $skipped++;
        continue;
    }

    $pdo->beginTransaction();
    try {
        if ($existing === false) {
            $ins = $pdo->prepare(
                'INSERT INTO pages (page_key, content, version, updated_at, updated_by)
                 VALUES (?, ?, 1, NOW(), ?)'
            );
            $ins->execute([$key, $json, 'migrate.php']);
            $version = 1;
        } else {
            $version = (int) $existing + 1;
            $upd = $pdo->prepare(
                'UPDATE pages SET content = ?, version = ?, updated_at = NOW(), updated_by = ?
                 WHERE page_key = ?'
            );
            $upd->execute([$json, $version, 'migrate.php', $key]);
        }

        $rev = $pdo->prepare(
            'INSERT INTO content_revisions (page_key, content, version, saved_at, saved_by, note)
             VALUES (?, ?, ?, NOW(), ?, ?)'
        );
        $rev->execute([$key, $json, $version, 'migrate.php', 'Imported from data/' . $key . '.json']);

        $pdo->commit();
        printf("  imported: %-26s version %d  (%s bytes)\n", $key, $version, number_format(strlen($json)));
        $imported++;
    } catch (Throwable $e) {
        $pdo->rollBack();
        fwrite(STDERR, "  FAILED: $key — " . $e->getMessage() . "\n");
    }
}

echo "\nimported: $imported   skipped: $skipped   missing/invalid: $missing\n";
