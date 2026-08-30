<?php
/**
 * cms-load.php
 * Reads a JSON data file from the /data/ directory and returns it as a PHP array.
 * Usage: $d = cms_load('index');  // loads data/index.json
 */
function cms_load(string $key): array {
    $path = __DIR__ . '/data/' . $key . '.json';
    if (!file_exists($path)) return [];
    $raw = file_get_contents($path);
    return json_decode($raw, true) ?? [];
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
