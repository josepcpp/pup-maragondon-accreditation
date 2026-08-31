<?php
/**
 * upload.php — Media file upload endpoint
 * POST multipart/form-data  field: "file"
 * Returns JSON: { ok, path, name, type, size } | { ok: false, error }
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

/** Converts a php.ini shorthand size ("40M", "1G") to bytes. */
function iniBytes(string $val): int {
    $val = trim($val);
    if ($val === '') return 0;
    $mult = ['k' => 1024, 'm' => 1048576, 'g' => 1073741824];
    return (int) ((float) $val * ($mult[strtolower(substr($val, -1))] ?? 1));
}

// A body larger than post_max_size arrives with $_POST and $_FILES both empty,
// so without this the user would see "missing CSRF token" instead of the real reason.
$postMax = iniBytes(ini_get('post_max_size'));
if (empty($_POST) && $postMax > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $postMax) {
    http_response_code(413);
    echo json_encode([
        'ok'    => false,
        'error' => 'File is too large for the server to accept (limit ' . round($postMax / 1048576) . ' MB).',
    ]);
    exit;
}

// ── CSRF check ────────────────────────────────────────────────────────────────
$csrfPost = $_POST['_csrf'] ?? '';
if (empty($csrfPost) || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) $csrfPost)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid or missing CSRF token']);
    exit;
}

// Each allowed MIME type maps to its destination folder AND the extension the
// file will be saved with. The extension is never taken from the uploaded
// filename: a file named "shell.php" carrying GIF magic bytes would otherwise be
// written into the web root as executable PHP.
// SVG is deliberately absent — it executes script when opened directly.
$mimeMap = [
    'image/jpeg'      => ['images', 'jpg'],
    'image/pjpeg'     => ['images', 'jpg'],
    'image/png'       => ['images', 'png'],
    'image/gif'       => ['images', 'gif'],
    'image/webp'      => ['images', 'webp'],
    'application/pdf' => ['pdfs',   'pdf'],
    'video/mp4'       => ['videos', 'mp4'],
    'video/webm'      => ['videos', 'webm'],
    'video/quicktime' => ['videos', 'mov'],
];

// Never advertise a ceiling higher than PHP will actually accept.
define('APP_MAX_UPLOAD', 100 * 1024 * 1024); // 100 MB — host larger PDFs on Drive
$serverMax = min(iniBytes(ini_get('upload_max_filesize')), $postMax);
$maxBytes  = $serverMax > 0 ? min(APP_MAX_UPLOAD, $serverMax) : APP_MAX_UPLOAD;

if (empty($_FILES['file'])) {
    echo json_encode(['ok' => false, 'error' => 'No file received']);
    exit;
}

$f = $_FILES['file'];

$errMsgs = [
    UPLOAD_ERR_INI_SIZE   => 'File exceeds server upload limit',
    UPLOAD_ERR_FORM_SIZE  => 'File exceeds form limit',
    UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded',
    UPLOAD_ERR_NO_FILE    => 'No file was sent',
    UPLOAD_ERR_NO_TMP_DIR => 'Missing temp folder on server',
    UPLOAD_ERR_CANT_WRITE => 'Cannot write to disk',
    UPLOAD_ERR_EXTENSION  => 'Upload blocked by server extension',
];

if ($f['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['ok' => false, 'error' => $errMsgs[$f['error']] ?? 'Upload error ' . $f['error']]);
    exit;
}

if (!is_uploaded_file($f['tmp_name'])) {
    echo json_encode(['ok' => false, 'error' => 'Invalid upload']);
    exit;
}

if ($f['size'] > $maxBytes) {
    echo json_encode([
        'ok'    => false,
        'error' => 'File exceeds the ' . round($maxBytes / 1048576) . ' MB upload limit',
    ]);
    exit;
}

$mime = mime_content_type($f['tmp_name']);
if (!isset($mimeMap[$mime])) {
    echo json_encode(['ok' => false, 'error' => 'File type not allowed: ' . $mime]);
    exit;
}

[$subdir, $ext] = $mimeMap[$mime];
$uploadDir      = __DIR__ . '/assets/uploads/' . $subdir . '/';

if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
    echo json_encode(['ok' => false, 'error' => 'Cannot create upload directory — check folder permissions']);
    exit;
}

$safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', pathinfo($f['name'], PATHINFO_FILENAME));
$safeName = trim(substr($safeName, 0, 80), '_-');
if ($safeName === '') $safeName = 'file';

// The random suffix also prevents two uploads in the same second colliding.
$filename = $safeName . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
$dest     = $uploadDir . $filename;

if (!move_uploaded_file($f['tmp_name'], $dest)) {
    echo json_encode(['ok' => false, 'error' => 'Could not save file — check folder permissions']);
    exit;
}

$relPath = 'assets/uploads/' . $subdir . '/' . $filename;

// Register the file. If this fails the file is removed again: the media library
// lists from the database, so a file on disk with no row is invisible and
// unusable. A clean failure the user can retry beats a silent orphan.
try {
    cms_db()->prepare(
        'INSERT INTO media (path, filename, original_name, type, mime, size_bytes, uploaded_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $relPath,
        $filename,
        mb_substr((string) $f['name'], 0, 255),
        $subdir,
        $mime,
        (int) $f['size'],
        (string) ($_SESSION['cms_user'] ?? 'admin'),
    ]);
} catch (Throwable $e) {
    @unlink($dest);
    error_log('upload: could not register ' . $relPath . ' — ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Could not record the upload — please try again']);
    exit;
}

echo json_encode([
    'ok'   => true,
    'path' => $relPath,
    'name' => $f['name'],
    'type' => $subdir,
    'size' => $f['size'],
]);
