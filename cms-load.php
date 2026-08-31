<?php
/**
 * cms-load.php
 * Reads page content and returns it as a PHP array.
 * Usage: $d = cms_load('index');
 */
require_once __DIR__ . '/db.php';

function cms_load(string $key): array {
    // index.php loads several program pages in a loop, so cache per request.
    static $cache = [];
    if (isset($cache[$key])) return $cache[$key];

    // The database is the source of truth. If it is unreachable the public site
    // falls back to the JSON mirror in data/ so a database hiccup does not take
    // the whole site down. Writes never fall back — they fail loudly instead.
    try {
        $st = cms_db()->prepare('SELECT content FROM pages WHERE page_key = ?');
        $st->execute([$key]);
        $raw = $st->fetchColumn();
        if ($raw !== false) {
            return $cache[$key] = (json_decode($raw, true) ?? []);
        }
    } catch (Throwable $e) {
        error_log('cms_load: database unavailable, using JSON fallback — ' . $e->getMessage());
    }

    $path = __DIR__ . '/data/' . $key . '.json';
    if (!is_file($path)) return $cache[$key] = [];
    return $cache[$key] = (json_decode(file_get_contents($path), true) ?? []);
}

/**
 * Safely outputs an HTML-escaped string.
 */
function e(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

/**
 * Extracts a bare YouTube video ID from any format:
 *   - Full watch URL:  https://www.youtube.com/watch?v=ID
 *   - Embed URL:       https://www.youtube.com/embed/ID
 *   - Short URL:       https://youtu.be/ID
 *   - Bare ID:         ID
 */
function yt_id(string $raw): string {
    $raw = trim($raw);
    if ($raw === '') return '';
    if (strpos($raw, 'youtu') !== false) {
        $p = parse_url($raw);
        $host = $p['host'] ?? '';
        $path = ltrim($p['path'] ?? '', '/');
        if (strpos($host, 'youtu.be') !== false) {
            return explode('?', $path)[0];
        }
        parse_str($p['query'] ?? '', $qs);
        if (!empty($qs['v'])) return $qs['v'];
        // embed URL: path = embed/ID or v/ID
        $parts = explode('/', $path);
        return end($parts);
    }
    return $raw;
}
