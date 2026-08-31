<?php
/**
 * cms-save.php
 * Receives a POST request from the admin panel and saves page content.
 *
 * POST body (JSON):
 *   { "page": "index", "version": 3, "data": { ... } }
 *
 * Security:
 *   - Validates the session and a CSRF token.
 *   - Only allows whitelisted page keys.
 *
 * Concurrency:
 *   The update only applies if the row still carries the version the editor
 *   loaded. If someone else saved in the meantime the update matches no rows and
 *   the editor is told, instead of silently overwriting their colleague's work.
 */

require_once __DIR__ . '/session.php';
cms_session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/db.php';

// ── Auth check ────────────────────────────────────────────────────────────────
if (empty($_SESSION['cms_auth'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

// ── CSRF check ────────────────────────────────────────────────────────────────
$csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($csrfHeader) || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) $csrfHeader)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid or missing CSRF token']);
    exit;
}

// ── Parse request ─────────────────────────────────────────────────────────────
$raw  = file_get_contents('php://input');
$body = json_decode($raw, true);

if (!$body || !isset($body['page'], $body['data'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid request body']);
    exit;
}

// ── Whitelist allowed page keys ───────────────────────────────────────────────
$allowed = cms_pages();

$page = $body['page'];

if (!in_array($page, $allowed, true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unknown page key: ' . $page]);
    exit;
}

$data = $body['data'];

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Data must be an object']);
    exit;
}

if (!isset($body['version']) || !is_numeric($body['version'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing version — reload the page and try again']);
    exit;
}
$clientVersion = (int) $body['version'];

$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

if ($json === false) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'JSON encode failed']);
    exit;
}

$who = (string) ($_SESSION['cms_user'] ?? 'admin');

try {
    $pdo = cms_db();
} catch (Throwable $e) {
    error_log('cms-save: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Database unavailable — your changes were not saved']);
    exit;
}

try {
    $pdo->beginTransaction();

    $cur = $pdo->prepare('SELECT version FROM pages WHERE page_key = ? FOR UPDATE');
    $cur->execute([$page]);
    $dbVersion = $cur->fetchColumn();

    if ($dbVersion === false) {
        // First ever save for this page.
        $newVersion = 1;
        $ins = $pdo->prepare(
            'INSERT INTO pages (page_key, content, version, updated_at, updated_by)
             VALUES (?, ?, ?, NOW(), ?)'
        );
        $ins->execute([$page, $json, $newVersion, $who]);
    } else {
        if ((int) $dbVersion !== $clientVersion) {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode([
                'ok'            => false,
                'conflict'      => true,
                'yourVersion'   => $clientVersion,
                'serverVersion' => (int) $dbVersion,
                'error'         => 'This page was changed by someone else while you were editing. '
                                 . 'Reload to get their changes — saving now would overwrite them.',
            ]);
            exit;
        }

        $newVersion = $clientVersion + 1;
        $upd = $pdo->prepare(
            'UPDATE pages SET content = ?, version = ?, updated_at = NOW(), updated_by = ?
             WHERE page_key = ? AND version = ?'
        );
        $upd->execute([$json, $newVersion, $who, $page, $clientVersion]);

        if ($upd->rowCount() === 0) {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode([
                'ok'       => false,
                'conflict' => true,
                'error'    => 'Save conflict — reload the page and try again.',
            ]);
            exit;
        }
    }

    $rev = $pdo->prepare(
        'INSERT INTO content_revisions (page_key, content, version, saved_at, saved_by)
         VALUES (?, ?, ?, NOW(), ?)'
    );
    $rev->execute([$page, $json, $newVersion, $who]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('cms-save: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not save — the database rejected the change']);
    exit;
}

// Keep the data/*.json fallback in step with what was just committed.
cms_write_mirror($page, $data);

echo json_encode(['ok' => true, 'saved' => $page, 'version' => $newVersion]);
