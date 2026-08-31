<?php
/**
 * rename.php — Rename a media file in the uploads directory.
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

$token = $_POST['_csrf'] ?? '';
if (empty($token) || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) $token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$oldPath = $_POST['old_path'] ?? '';
$newName = $_POST['new_name'] ?? '';

if (!$oldPath || !$newName) {
    echo json_encode(['ok' => false, 'error' => 'Missing parameters']);
    exit;
}

// Prevent directory traversal
if (strpos($oldPath, '..') !== false || strpos($newName, '/') !== false || strpos($newName, '\\') !== false) {
    echo json_encode(['ok' => false, 'error' => 'Invalid path']);
    exit;
}

// Sanitize new filename — alphanumeric, dash, underscore, dot only
$newName = preg_replace('/[^a-zA-Z0-9._\-]/', '_', $newName);
$newName = trim($newName, '._');

if (!$newName) {
    echo json_encode(['ok' => false, 'error' => 'Invalid filename']);
    exit;
}

// Preserve original extension
$ext        = strtolower(pathinfo($oldPath, PATHINFO_EXTENSION));
$newBase    = pathinfo($newName, PATHINFO_FILENAME);
$newName    = $newBase . '.' . $ext;

$oldFull = __DIR__ . '/' . ltrim($oldPath, '/');
if (!file_exists($oldFull) || !is_file($oldFull)) {
    echo json_encode(['ok' => false, 'error' => 'File not found']);
    exit;
}

// Only allow files inside uploads directory
$realOld    = realpath($oldFull);
$uploadsDir = realpath(__DIR__ . '/assets/uploads');
if (!$realOld || !str_starts_with($realOld, $uploadsDir)) {
    echo json_encode(['ok' => false, 'error' => 'File outside allowed directory']);
    exit;
}

$newFull = dirname($oldFull) . '/' . $newName;

if (file_exists($newFull)) {
    echo json_encode(['ok' => false, 'error' => 'A file with that name already exists']);
    exit;
}

if (!rename($oldFull, $newFull)) {
    echo json_encode(['ok' => false, 'error' => 'Rename failed — check file permissions']);
    exit;
}

$newPath = dirname($oldPath) . '/' . $newName;

// Keep the media row in step. If the update fails, put the file back so the
// table and the disk cannot disagree about where it lives.
try {
    cms_db()->prepare('UPDATE media SET path = ?, filename = ? WHERE path = ?')
            ->execute([$newPath, $newName, $oldPath]);
} catch (Throwable $e) {
    @rename($newFull, $oldFull);
    error_log('rename: could not update media row for ' . $oldPath . ' — ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Could not record the rename — the file was left unchanged']);
    exit;
}

echo json_encode(['ok' => true, 'new_path' => $newPath, 'new_name' => $newName]);
