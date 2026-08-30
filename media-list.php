<?php
/**
 * media-list.php — Returns a JSON list of all uploaded media files.
 * GET request — requires admin session.
 */
session_start();
header('Content-Type: application/json');

if (empty($_SESSION['cms_auth'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

$base = __DIR__ . '/assets/uploads/';
$dirs = ['images', 'pdfs', 'videos'];
$files = [];

foreach ($dirs as $dir) {
    $fullDir = $base . $dir . '/';
    if (!is_dir($fullDir)) continue;
    foreach (glob($fullDir . '*') as $fp) {
        if (!is_file($fp)) continue;
        $files[] = [
            'path'     => 'assets/uploads/' . $dir . '/' . basename($fp),
            'name'     => basename($fp),
            'type'     => $dir,
            'size'     => filesize($fp),
            'modified' => filemtime($fp),
        ];
    }
}

// Newest first
usort($files, fn($a, $b) => $b['modified'] - $a['modified']);

echo json_encode(['ok' => true, 'files' => $files]);
