<?php
/**
 * revisions.php — read and restore page revision history.
 *
 * POST (form-encoded), all actions require a valid session and CSRF token:
 *   action=list     page=<key>                → revision metadata for that page
 *   action=get      page=<key>  version=<n>   → full content of one revision
 *   action=restore  page=<key>  version=<n>   → re-apply that revision
 *
 * Restoring never rewrites history. The old content is written as a NEW version,
 * so the restore itself is recorded and the versions in between stay readable.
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
    echo json_encode(['ok' => false, 'error' => 'Invalid or missing CSRF token']);
    exit;
}

$action = $_POST['action'] ?? '';
$page   = $_POST['page']   ?? '';

if (!in_array($page, cms_pages(), true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unknown page key']);
    exit;
}

try {
    $pdo = cms_db();
} catch (Throwable $e) {
    error_log('revisions: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Database unavailable']);
    exit;
}

// Cap how much history one response can carry; these pages are large.
const REVISION_LIST_LIMIT = 100;

try {
    switch ($action) {

        case 'list':
            $cur = $pdo->prepare('SELECT version FROM pages WHERE page_key = ?');
            $cur->execute([$page]);
            $currentVersion = (int) $cur->fetchColumn();

            // CHAR_LENGTH rather than the content itself: a page can be 67 KB and
            // the list would otherwise return megabytes.
            $st = $pdo->prepare(
                'SELECT version, saved_at, saved_by, note, CHAR_LENGTH(content) AS size
                 FROM content_revisions
                 WHERE page_key = ?
                 ORDER BY version DESC, id DESC
                 LIMIT ' . REVISION_LIST_LIMIT
            );
            $st->execute([$page]);

            echo json_encode([
                'ok'      => true,
                'page'    => $page,
                'current' => $currentVersion,
                'items'   => $st->fetchAll(),
            ]);
            break;

        case 'get':
            $version = (int) ($_POST['version'] ?? 0);
            $st = $pdo->prepare(
                'SELECT content, saved_at, saved_by FROM content_revisions
                 WHERE page_key = ? AND version = ? ORDER BY id DESC LIMIT 1'
            );
            $st->execute([$page, $version]);
            $row = $st->fetch();

            if (!$row) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Revision not found']);
                exit;
            }

            echo json_encode([
                'ok'       => true,
                'version'  => $version,
                'saved_at' => $row['saved_at'],
                'saved_by' => $row['saved_by'],
                'data'     => json_decode($row['content'], true),
            ]);
            break;

        case 'restore':
            $version = (int) ($_POST['version'] ?? 0);
            $who     = (string) ($_SESSION['cms_user'] ?? 'admin');

            $pdo->beginTransaction();

            $st = $pdo->prepare(
                'SELECT content FROM content_revisions
                 WHERE page_key = ? AND version = ? ORDER BY id DESC LIMIT 1'
            );
            $st->execute([$page, $version]);
            $content = $st->fetchColumn();

            if ($content === false) {
                $pdo->rollBack();
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Revision not found']);
                exit;
            }

            $cur = $pdo->prepare('SELECT version FROM pages WHERE page_key = ? FOR UPDATE');
            $cur->execute([$page]);
            $currentVersion = (int) $cur->fetchColumn();
            $newVersion     = $currentVersion + 1;

            $upd = $pdo->prepare(
                'UPDATE pages SET content = ?, version = ?, updated_at = NOW(), updated_by = ?
                 WHERE page_key = ?'
            );
            $upd->execute([$content, $newVersion, $who, $page]);

            $rev = $pdo->prepare(
                'INSERT INTO content_revisions (page_key, content, version, saved_at, saved_by, note)
                 VALUES (?, ?, ?, NOW(), ?, ?)'
            );
            $rev->execute([$page, $content, $newVersion, $who, 'Restored from version ' . $version]);

            $pdo->commit();

            cms_write_mirror($page, json_decode($content, true) ?? []);

            echo json_encode([
                'ok'           => true,
                'page'         => $page,
                'restoredFrom' => $version,
                'version'      => $newVersion,
                'data'         => json_decode($content, true),
            ]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Unknown action']);
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('revisions: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not read revision history']);
}
