<?php
/**
 * cms-save.php
 * Receives a POST request from the admin panel and saves JSON data to the correct file.
 *
 * POST body (JSON):
 *   { "page": "index", "token": "...", "data": { ... } }
 *
 * Security:
 *   - Validates the session token set during admin login.
 *   - Only allows whitelisted page keys.
 *   - Writes atomically using a temp file + rename.
 */

session_start();
header('Content-Type: application/json');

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
$raw = file_get_contents('php://input');
$body = json_decode($raw, true);

if (!$body || !isset($body['page'], $body['data'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid request body']);
    exit;
}

// ── Whitelist allowed page keys ───────────────────────────────────────────────
$allowed = [
    'index',
    'about',
    'good-governance',
    'accreditation-taskforce',
    'exhibit',
    'certificate',
    'bsme-program',
    'bsme-compliance',
    'bsee-program',
    'bsee-compliance',
    'bsece-program',
    'bsece-compliance',
    'bseden-program',
    'bseden-compliance',
    'bsba-hrm-program',
    'bsba-hrm-compliance',
];

$page = $body['page'];

if (!in_array($page, $allowed, true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unknown page key: ' . $page]);
    exit;
}

// ── Sanitize / validate data (basic) ─────────────────────────────────────────
$data = $body['data'];

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Data must be an object']);
    exit;
}

// ── Write atomically ──────────────────────────────────────────────────────────
$dir      = __DIR__ . '/data/';
$filePath = $dir . $page . '.json';
$tmpPath  = $filePath . '.tmp';

$json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

if ($json === false) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'JSON encode failed']);
    exit;
}

if (file_put_contents($tmpPath, $json) === false) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not write temp file — check folder permissions']);
    exit;
}

if (!rename($tmpPath, $filePath)) {
    @unlink($tmpPath);
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not rename temp file']);
    exit;
}

echo json_encode(['ok' => true, 'saved' => $page]);
