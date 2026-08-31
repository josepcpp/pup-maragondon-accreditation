<?php
/**
 * session.php — starts the CMS session with consistent, hardened cookie flags.
 *
 * Every endpoint must use this instead of calling session_start() directly.
 * These options only take effect if they are set *before* the session starts,
 * and previously only admin.php set them — so an endpoint hit first, before any
 * login, would create a session cookie without them.
 */

function cms_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    // Refuse a session ID the server never issued, which is what makes session
    // fixation possible.
    ini_set('session.use_strict_mode', '1');

    // Keep the cookie away from JavaScript, so an XSS bug cannot read it.
    ini_set('session.cookie_httponly', '1');

    // Not sent on cross-site requests, which blunts CSRF as a second line behind
    // the tokens the write endpoints already check.
    ini_set('session.cookie_samesite', 'Lax');

    // Only mark the cookie Secure when the request genuinely arrived over TLS.
    // Forcing it on plain HTTP would stop the browser sending the cookie back at
    // all and lock everyone out; this switches itself on once the site has a
    // certificate. The forwarded header covers hosts that terminate TLS upstream.
    $https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
          || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    if ($https) {
        ini_set('session.cookie_secure', '1');
    }

    // Version and framework banners are free reconnaissance; drop what PHP adds.
    header_remove('X-Powered-By');

    session_start();
}
