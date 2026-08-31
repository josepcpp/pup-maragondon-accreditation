<?php
/**
 * backup.php — dumps the content database to backups/ as a gzipped .sql file.
 *
 * Usage:
 *   php backup.php                     create a backup and rotate old ones
 *   php backup.php --list              list existing backups
 *   php backup.php --restore <file>    restore a backup (asks for confirmation)
 *   php backup.php --keep=30           keep 30 backups instead of the default 14
 *   php backup.php --prune-revisions=20  keep only the newest 20 revisions per page
 *
 * The data/*.json mirror only holds current content. This is what protects the
 * revision history, so it is worth scheduling — see the README.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/config.php';

const BACKUP_DIR     = __DIR__ . '/backups';
const DEFAULT_KEEP   = 14;

/** Finds mysqldump, preferring an explicit path in config.php. */
function findMysqldump(): string
{
    if (defined('MYSQLDUMP_PATH') && is_file(MYSQLDUMP_PATH)) {
        return MYSQLDUMP_PATH;
    }
    $candidates = [
        'C:/xampp/mysql/bin/mysqldump.exe',
        '/usr/bin/mysqldump',
        '/usr/local/bin/mysqldump',
        '/opt/lampp/bin/mysqldump',
    ];
    foreach ($candidates as $c) {
        if (is_file($c)) return $c;
    }
    fwrite(STDERR, "Could not find mysqldump. Set MYSQLDUMP_PATH in config.php.\n");
    exit(1);
}

function findMysqlClient(): string
{
    $dump = findMysqldump();
    $client = preg_replace('/mysqldump(\.exe)?$/', 'mysql$1', $dump);
    if (!is_file($client)) {
        fwrite(STDERR, "Could not find the mysql client next to mysqldump.\n");
        exit(1);
    }
    return $client;
}

/**
 * Credentials go in a temp defaults-file rather than on the command line, where
 * they would be visible to anyone running a process listing.
 */
function credentialsFile(?string $user = null, ?string $pass = null): string
{
    $path = tempnam(sys_get_temp_dir(), 'cmsdb');
    file_put_contents(
        $path,
        "[client]\nuser=" . ($user ?? DB_USER) . "\npassword=\"" . ($pass ?? DB_PASS) . "\"\nhost=" . DB_HOST . "\n"
    );
    @chmod($path, 0600);
    return $path;
}

function humanSize(int $bytes): string
{
    if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' MB';
    if ($bytes >= 1024)    return round($bytes / 1024, 1) . ' KB';
    return $bytes . ' B';
}

if (!is_dir(BACKUP_DIR) && !mkdir(BACKUP_DIR, 0755, true)) {
    fwrite(STDERR, "Could not create " . BACKUP_DIR . "\n");
    exit(1);
}

// Keep the directory unreachable over HTTP even if it is recreated later.
$guard = BACKUP_DIR . '/.htaccess';
if (!is_file($guard)) {
    file_put_contents($guard, "# Database dumps — never reachable over HTTP.\n"
        . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
        . "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n\n"
        . "Options -Indexes\n");
}

$args = array_slice($argv, 1);

// ── List ──────────────────────────────────────────────────────────────────────
if (in_array('--list', $args, true)) {
    $files = glob(BACKUP_DIR . '/backup-*.sql.gz') ?: [];
    rsort($files);
    if (!$files) { echo "No backups yet.\n"; exit(0); }
    printf("%-42s %10s  %s\n", 'FILE', 'SIZE', 'CREATED');
    foreach ($files as $f) {
        printf("%-42s %10s  %s\n", basename($f), humanSize(filesize($f)), date('Y-m-d H:i:s', filemtime($f)));
    }
    echo "\n" . count($files) . " backup(s) in backups/\n";
    exit(0);
}

// ── Restore ───────────────────────────────────────────────────────────────────
$restoreIdx = array_search('--restore', $args, true);
if ($restoreIdx !== false) {
    $name = $args[$restoreIdx + 1] ?? '';
    if ($name === '') { fwrite(STDERR, "Usage: php backup.php --restore <file>\n"); exit(1); }

    // basename() so a path cannot escape the backups directory.
    $path = BACKUP_DIR . '/' . basename($name);
    if (!is_file($path)) { fwrite(STDERR, "No such backup: " . basename($name) . "\n"); exit(1); }

    echo "This REPLACES everything in the '" . DB_NAME . "' database with the contents of\n";
    echo basename($path) . " (" . humanSize(filesize($path)) . ", " . date('Y-m-d H:i:s', filemtime($path)) . ").\n";
    echo "Current pages and revision history will be overwritten.\n\n";
    echo "Type 'restore' to continue: ";
    if (trim((string) fgets(STDIN)) !== 'restore') { echo "Cancelled.\n"; exit(0); }

    $sqlTmp = tempnam(sys_get_temp_dir(), 'restore') . '.sql';
    $in  = gzopen($path, 'rb');
    $out = fopen($sqlTmp, 'wb');
    while (!gzeof($in)) fwrite($out, gzread($in, 262144));
    gzclose($in); fclose($out);

    // The dump recreates the tables, so restoring needs DROP and CREATE. The
    // application account deliberately has neither, so ask for an administrative
    // account here rather than widening the privileges the site runs with.
    echo "
Database admin user [root]: ";
    $adminUser = trim((string) fgets(STDIN));
    if ($adminUser === '') $adminUser = 'root';
    echo "Password for $adminUser (blank if none): ";
    $adminPass = rtrim((string) fgets(STDIN), "
");

    $cred = credentialsFile($adminUser, $adminPass);
    $cmd  = escapeshellarg(findMysqlClient())
          . ' --defaults-extra-file=' . escapeshellarg($cred)
          . ' --default-character-set=utf8mb4 ' . escapeshellarg(DB_NAME)
          . ' < ' . escapeshellarg($sqlTmp);
    exec($cmd . ' 2>&1', $out2, $code);
    @unlink($cred); @unlink($sqlTmp);

    if ($code !== 0) {
        fwrite(STDERR, "Restore failed:\n" . implode("\n", $out2) . "\n");
        exit(1);
    }
    echo "Restored from " . basename($path) . "\n";
    exit(0);
}

// ── Prune revision history ────────────────────────────────────────────────────
foreach ($args as $a) {
    if (!preg_match('/^--prune-revisions=(\d+)$/', $a, $m)) continue;

    $keepPer = max(1, (int) $m[1]);
    $pdo     = cms_db();
    $total   = 0;

    // Deleting by version keeps the newest N per page. The row matching the
    // page's current version is always among them, so the live content can never
    // be left without its own history entry.
    foreach ($pdo->query('SELECT page_key FROM pages')->fetchAll(PDO::FETCH_COLUMN) as $key) {
        $st = $pdo->prepare(
            'SELECT version FROM content_revisions WHERE page_key = ?
             ORDER BY version DESC, id DESC LIMIT 1 OFFSET ' . $keepPer
        );
        $st->execute([$key]);
        $cutoff = $st->fetchColumn();
        if ($cutoff === false) continue;   // fewer revisions than the limit

        $del = $pdo->prepare('DELETE FROM content_revisions WHERE page_key = ? AND version <= ?');
        $del->execute([$key, (int) $cutoff]);
        if ($del->rowCount() > 0) {
            printf("  %-26s removed %d old revision(s)\n", $key, $del->rowCount());
            $total += $del->rowCount();
        }
    }

    echo $total > 0
        ? "Pruned $total revision(s), keeping the newest $keepPer per page.\n"
        : "Nothing to prune — no page has more than $keepPer revision(s).\n";
    exit(0);
}
// ── Create ────────────────────────────────────────────────────────────────────
$keep = DEFAULT_KEEP;
foreach ($args as $a) {
    if (preg_match('/^--keep=(\d+)$/', $a, $m)) $keep = max(1, (int) $m[1]);
}

$stamp   = date('Ymd-His');
$sqlTmp  = BACKUP_DIR . '/.backup-' . $stamp . '.sql.part';
$gzFinal = BACKUP_DIR . '/backup-' . $stamp . '.sql.gz';

$cred = credentialsFile();
$cmd  = escapeshellarg(findMysqldump())
      . ' --defaults-extra-file=' . escapeshellarg($cred)
      // --single-transaction gives a consistent InnoDB snapshot without needing
      // LOCK TABLES, which the least-privilege account does not have.
      . ' --single-transaction --no-tablespaces --default-character-set=utf8mb4'
      . ' ' . escapeshellarg(DB_NAME)
      . ' > ' . escapeshellarg($sqlTmp);

exec($cmd . ' 2>&1', $errOut, $code);
@unlink($cred);

if ($code !== 0 || !is_file($sqlTmp) || filesize($sqlTmp) === 0) {
    @unlink($sqlTmp);
    fwrite(STDERR, "mysqldump failed:\n" . implode("\n", $errOut) . "\n");
    exit(1);
}

// A dump missing the table definitions would restore to an empty database, so
// check before treating the file as a usable backup.
$head = (string) file_get_contents($sqlTmp, false, null, 0, 65536);
if (strpos($head, 'CREATE TABLE') === false) {
    @unlink($sqlTmp);
    fwrite(STDERR, "Dump contains no CREATE TABLE statements — not saving it.\n");
    exit(1);
}

$rawSize = (int) filesize($sqlTmp);

$in  = fopen($sqlTmp, 'rb');
$out = gzopen($gzFinal, 'wb9');
while (!feof($in)) gzwrite($out, (string) fread($in, 262144));
fclose($in); gzclose($out);
@unlink($sqlTmp);

printf(
    "Created %s (%s, from %s uncompressed)
",
    basename($gzFinal),
    humanSize((int) filesize($gzFinal)),
    humanSize($rawSize)
);

// ── Rotate ────────────────────────────────────────────────────────────────────
$files = glob(BACKUP_DIR . '/backup-*.sql.gz') ?: [];
rsort($files);
$removed = 0;
foreach (array_slice($files, $keep) as $old) {
    if (@unlink($old)) $removed++;
}
echo "Keeping " . min(count($files), $keep) . " backup(s)"
   . ($removed ? ", removed $removed older one(s)" : '') . ".\n";
