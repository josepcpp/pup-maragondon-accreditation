<?php
/**
 * archive.php — Recycle Bin backend for the CMS Media Library.
 * Handles: archive, restore, delete (permanent), list.
 * Auto-purges files archived more than 30 days ago on every request.
 */
session_start();
header('Content-Type: application/json');

if (empty($_SESSION['cms_auth'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

define('RECYCLE_DIR', __DIR__ . '/assets/uploads/recycle/');
define('META_FILE',   __DIR__ . '/data/archive-meta.json');

if (!is_dir(RECYCLE_DIR)) mkdir(RECYCLE_DIR, 0755, true);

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

// ── Metadata helpers ──────────────────────────────────────────────────────────
function loadMeta(): array {
    if (!file_exists(META_FILE)) return [];
    return json_decode(file_get_contents(META_FILE), true) ?? [];
}

function saveMeta(array $meta): void {
    file_put_contents(META_FILE, json_encode(array_values($meta), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

// ── Auto-cleanup: permanently delete entries older than 30 days ───────────────
function autoCleanup(): void {
    $meta    = loadMeta();
    $changed = false;
    foreach ($meta as $k => $entry) {
        if (time() - strtotime($entry['archived_at']) > 30 * 86400) {
            $fp = RECYCLE_DIR . $entry['filename'];
            if (file_exists($fp)) unlink($fp);
            unset($meta[$k]);
            $changed = true;
        }
    }
    if ($changed) saveMeta($meta);
}

autoCleanup();

$action = $_POST['action'] ?? ($_GET['action'] ?? '');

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
            $filename    = pathinfo($filename, PATHINFO_FILENAME) . '_' . uniqid() . '.' . pathinfo($filename, PATHINFO_EXTENSION);
            $recyclePath = RECYCLE_DIR . $filename;
        }
        if (!rename($fullPath, $recyclePath)) {
            echo json_encode(['ok' => false, 'error' => 'Could not move file to recycle bin.']);
            exit;
        }
        $meta   = loadMeta();
        $meta[] = [
            'original_path' => $path,
            'filename'      => $filename,
            'archived_at'   => date('c'),
            'expires_at'    => date('c', strtotime('+30 days')),
        ];
        saveMeta($meta);
        echo json_encode(['ok' => true]);
        break;

    case 'restore':
        requireCsrf();
        $filename = $_POST['filename'] ?? '';
        if (!validateFilename($filename)) {
            echo json_encode(['ok' => false, 'error' => 'Invalid filename.']);
            exit;
        }
        $meta  = loadMeta();
        $entry = null;
        $idx   = null;
        foreach ($meta as $i => $m) {
            if ($m['filename'] === $filename) { $entry = $m; $idx = $i; break; }
        }
        if ($entry === null) {
            echo json_encode(['ok' => false, 'error' => 'Not found in recycle bin.']);
            exit;
        }
        $recyclePath  = RECYCLE_DIR . $filename;
        $originalFull = __DIR__ . '/' . ltrim($entry['original_path'], '/');
        $dir = dirname($originalFull);
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        if (file_exists($originalFull)) {
            // Avoid overwriting an existing file with the same name
            $originalFull = $dir . '/' . pathinfo(basename($originalFull), PATHINFO_FILENAME)
                          . '_restored_' . uniqid() . '.' . pathinfo(basename($originalFull), PATHINFO_EXTENSION);
            $entry['original_path'] = 'assets/uploads/' . basename($dir) . '/' . basename($originalFull);
        }
        rename($recyclePath, $originalFull);
        unset($meta[$idx]);
        saveMeta($meta);
        echo json_encode(['ok' => true, 'path' => $entry['original_path']]);
        break;

    case 'delete':
        requireCsrf();
        $filename = $_POST['filename'] ?? '';
        if (!validateFilename($filename)) {
            echo json_encode(['ok' => false, 'error' => 'Invalid filename.']);
            exit;
        }
        $meta = loadMeta();
        $idx  = null;
        foreach ($meta as $i => $m) {
            if ($m['filename'] === $filename) { $idx = $i; break; }
        }
        if ($idx === null) {
            echo json_encode(['ok' => false, 'error' => 'Not found in recycle bin.']);
            exit;
        }
        $fp = RECYCLE_DIR . $filename;
        if (file_exists($fp)) unlink($fp);
        unset($meta[$idx]);
        saveMeta($meta);
        echo json_encode(['ok' => true]);
        break;

    case 'list':
        // GET — no state-changing operation, CSRF not required
        $meta = loadMeta();
        echo json_encode(['ok' => true, 'files' => $meta]);
        break;

    default:
        echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
}
