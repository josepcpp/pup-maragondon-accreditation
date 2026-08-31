<?php
/**
 * archive.php — Recycle Bin backend for the CMS Media Library.
 * Handles: archive, restore, delete (permanent), list.
 * Auto-purges entries archived more than 30 days ago on every request.
 *
 * State lives in the media table (archived_at / archived_by / original_path)
 * rather than data/archive-meta.json, so it is transactional and stays
 * consistent with the rest of the media library.
 */
require_once __DIR__ . '/session.php';
cms_session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/db.php';

if (empty($_SESSION['cms_auth'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

define('RECYCLE_DIR', __DIR__ . '/assets/uploads/recycle/');
define('RECYCLE_REL', 'assets/uploads/recycle/');
define('RETENTION_DAYS', 30);

if (!is_dir(RECYCLE_DIR)) mkdir(RECYCLE_DIR, 0755, true);

try {
    $pdo = cms_db();
} catch (Throwable $e) {
    error_log('archive: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Database unavailable']);
    exit;
}

// ── CSRF validation ───────────────────────────────────────────────────────────
function requireCsrf(): void {
    $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($token) || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) $token)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Invalid or missing CSRF token']);
        exit;
    }
}

// ── Path validation ───────────────────────────────────────────────────────────
function validateUploadPath(string $path): bool {
    $p = str_replace('\\', '/', $path);
    if (strpos($p, '..') !== false) return false;
    // Must be exactly: assets/uploads/{images|pdfs|videos}/filename
    return (bool) preg_match('#^assets/uploads/(images|pdfs|videos)/[^/]+$#', $p);
}

function validateFilename(string $filename): bool {
    // Must be a simple filename with no path separators
    return !empty($filename)
        && $filename === basename($filename)
        && strpos($filename, '..') === false
        && preg_match('#^[^/\\\\]+$#', $filename);
}

// ── Auto-cleanup: permanently delete entries past the retention window ────────
function autoCleanup(PDO $pdo): void {
    $st = $pdo->query(
        'SELECT id, filename FROM media
         WHERE archived_at IS NOT NULL
           AND archived_at < (NOW() - INTERVAL ' . RETENTION_DAYS . ' DAY)'
    );

    foreach ($st->fetchAll() as $row) {
        $fp = RECYCLE_DIR . $row['filename'];
        if (is_file($fp)) @unlink($fp);
        $pdo->prepare('DELETE FROM media WHERE id = ?')->execute([$row['id']]);
    }
}

autoCleanup($pdo);

$action = $_POST['action'] ?? ($_GET['action'] ?? '');
$who    = (string) ($_SESSION['cms_user'] ?? 'admin');

switch ($action) {

    case 'archive':
        requireCsrf();
        $path = $_POST['path'] ?? '';
        if (!validateUploadPath($path)) {
            echo json_encode(['ok' => false, 'error' => 'Invalid file path.']);
            exit;
        }

        $fullPath = __DIR__ . '/' . $path;
        if (!file_exists($fullPath)) {
            echo json_encode(['ok' => false, 'error' => 'File not found.']);
            exit;
        }

        $filename    = basename($path);
        $recyclePath = RECYCLE_DIR . $filename;
        if (file_exists($recyclePath)) {
            $filename    = pathinfo($filename, PATHINFO_FILENAME) . '_' . uniqid()
                         . '.' . pathinfo($filename, PATHINFO_EXTENSION);
            $recyclePath = RECYCLE_DIR . $filename;
        }

        if (!rename($fullPath, $recyclePath)) {
            echo json_encode(['ok' => false, 'error' => 'Could not move file to recycle bin.']);
            exit;
        }

        try {
            $upd = $pdo->prepare(
                'UPDATE media
                 SET path = ?, filename = ?, archived_at = NOW(), archived_by = ?, original_path = ?
                 WHERE path = ? AND archived_at IS NULL'
            );
            $upd->execute([RECYCLE_REL . $filename, $filename, $who, $path, $path]);

            // A file that predates the media table has no row yet. Record it now
            // rather than refusing to archive it.
            if ($upd->rowCount() === 0) {
                preg_match('#^assets/uploads/([a-z]+)/#', $path, $m);
                $pdo->prepare(
                    'INSERT INTO media (path, filename, type, size_bytes, archived_at, archived_by, original_path)
                     VALUES (?, ?, ?, ?, NOW(), ?, ?)'
                )->execute([
                    RECYCLE_REL . $filename,
                    $filename,
                    $m[1] ?? 'images',
                    is_file($recyclePath) ? (int) filesize($recyclePath) : 0,
                    $who,
                    $path,
                ]);
            }
        } catch (Throwable $e) {
            // Put the file back so disk and table cannot disagree.
            @rename($recyclePath, $fullPath);
            error_log('archive: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['ok' => false, 'error' => 'Could not record the archive — the file was left in place.']);
            exit;
        }

        echo json_encode(['ok' => true]);
        break;

    case 'restore':
        requireCsrf();
        $filename = $_POST['filename'] ?? '';
        if (!validateFilename($filename)) {
            echo json_encode(['ok' => false, 'error' => 'Invalid filename.']);
            exit;
        }

        $st = $pdo->prepare(
            'SELECT id, original_path FROM media
             WHERE filename = ? AND archived_at IS NOT NULL LIMIT 1'
        );
        $st->execute([$filename]);
        $entry = $st->fetch();

        if (!$entry) {
            echo json_encode(['ok' => false, 'error' => 'Not found in recycle bin.']);
            exit;
        }

        $recyclePath  = RECYCLE_DIR . $filename;
        $originalRel  = ltrim((string) $entry['original_path'], '/');
        $originalFull = __DIR__ . '/' . $originalRel;
        $dir          = dirname($originalFull);

        if (!is_dir($dir)) mkdir($dir, 0755, true);

        if (file_exists($originalFull)) {
            // Something already occupies the original name; restore alongside it.
            $base         = pathinfo(basename($originalFull), PATHINFO_FILENAME);
            $ext          = pathinfo(basename($originalFull), PATHINFO_EXTENSION);
            $newName      = $base . '_restored_' . uniqid() . '.' . $ext;
            $originalFull = $dir . '/' . $newName;
            $originalRel  = 'assets/uploads/' . basename($dir) . '/' . $newName;
        }

        if (!rename($recyclePath, $originalFull)) {
            echo json_encode(['ok' => false, 'error' => 'Could not move the file back.']);
            exit;
        }

        try {
            $pdo->prepare(
                'UPDATE media
                 SET path = ?, filename = ?, archived_at = NULL, archived_by = NULL, original_path = NULL
                 WHERE id = ?'
            )->execute([$originalRel, basename($originalFull), $entry['id']]);
        } catch (Throwable $e) {
            @rename($originalFull, $recyclePath);
            error_log('restore: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['ok' => false, 'error' => 'Could not record the restore — the file stayed in the recycle bin.']);
            exit;
        }

        echo json_encode(['ok' => true, 'path' => $originalRel]);
        break;

    case 'delete':
        requireCsrf();
        $filename = $_POST['filename'] ?? '';
        if (!validateFilename($filename)) {
            echo json_encode(['ok' => false, 'error' => 'Invalid filename.']);
            exit;
        }

        $st = $pdo->prepare('SELECT id FROM media WHERE filename = ? AND archived_at IS NOT NULL LIMIT 1');
        $st->execute([$filename]);
        $id = $st->fetchColumn();

        if ($id === false) {
            echo json_encode(['ok' => false, 'error' => 'Not found in recycle bin.']);
            exit;
        }

        $fp = RECYCLE_DIR . $filename;
        if (is_file($fp)) @unlink($fp);
        $pdo->prepare('DELETE FROM media WHERE id = ?')->execute([$id]);

        echo json_encode(['ok' => true]);
        break;

    case 'list':
        // GET — no state-changing operation, CSRF not required
        $rows = $pdo->query(
            'SELECT filename, original_path, archived_at, archived_by,
                    DATE_ADD(archived_at, INTERVAL ' . RETENTION_DAYS . ' DAY) AS expires_at
             FROM media
             WHERE archived_at IS NOT NULL
             ORDER BY archived_at DESC'
        )->fetchAll();

        // The admin panel parses these as dates, so hand back ISO-8601 exactly
        // as the JSON file used to.
        foreach ($rows as &$r) {
            $r['archived_at'] = date('c', strtotime($r['archived_at']));
            $r['expires_at']  = date('c', strtotime($r['expires_at']));
        }
        unset($r);

        echo json_encode(['ok' => true, 'files' => $rows]);
        break;

    default:
        echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
}
