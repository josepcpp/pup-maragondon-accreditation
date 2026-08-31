<?php
/**
 * media-list.php — Returns a JSON list of all live (non-archived) media files.
 * GET request — requires admin session.
 *
 * Reads from the media table rather than globbing assets/uploads/ on every
 * request. Rows whose file has since disappeared from disk are skipped, so a
 * file deleted outside the CMS does not show up as a broken entry; run
 * `php migrate.php --media` to reconcile the table with what is actually there.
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

try {
    $pdo = cms_db();
} catch (Throwable $e) {
    error_log('media-list: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Database unavailable']);
    exit;
}

$rows = $pdo->query(
    'SELECT path, filename, original_name, type, size_bytes, uploaded_at, uploaded_by
     FROM media
     WHERE archived_at IS NULL
     ORDER BY uploaded_at DESC, id DESC'
)->fetchAll();

$files   = [];
$missing = 0;

foreach ($rows as $r) {
    $full = __DIR__ . '/' . $r['path'];
    if (!is_file($full)) { $missing++; continue; }

    $files[] = [
        'path'     => $r['path'],
        'name'     => $r['filename'],
        'original' => $r['original_name'],
        'type'     => $r['type'],
        'size'     => (int) $r['size_bytes'],
        'modified' => strtotime($r['uploaded_at']),
        'uploader' => $r['uploaded_by'],
    ];
}

echo json_encode([
    'ok'      => true,
    'files'   => $files,
    // Surfaced rather than hidden, so drift between table and disk is visible.
    'missing' => $missing,
]);
