<?php
/**
 * admin.php — PUP Maragondon CMS Admin Panel
 */

// ── Secure session settings ───────────────────────────────────────────────────
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_samesite', 'Lax');
ini_set('session.use_strict_mode', 1);
session_start();

// The password lives in config.php, which is excluded from version control.
// Copy config.sample.php to config.php and set it there.
$configFile = __DIR__ . '/config.php';
if (!file_exists($configFile)) {
    http_response_code(500);
    exit('Missing config.php — copy config.sample.php to config.php and run: php hash-password.php');
}
require_once $configFile;
require_once __DIR__ . '/db.php';

// Accounts live in the users table now. config.php only needs the database
// credentials; CMS_PASSWORD_HASH is no longer consulted at login.
if (!defined('DB_NAME')) {
    http_response_code(500);
    exit('Database settings are missing from config.php.');
}

// A valid bcrypt hash of a random string, never matched by any real password.
// Used so a login attempt for a non-existent username still performs the same
// work as one for a real account.
define('DUMMY_HASH', '$2y$10$j1iK12dLTevn5xNefXYfFu/YIvliiWuZsYwk2VpENOg0EOxNKJFlG');

define('CMS_DATA_DIR', __DIR__ . '/data/');
define('SESSION_TIMEOUT', 1800); // 30 minutes

// ── Session timeout ───────────────────────────────────────────────────────────
if (!empty($_SESSION['cms_auth'])) {
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_TIMEOUT) {
        session_unset();
        session_destroy();
        header('Location: admin.php?timeout=1');
        exit;
    }
    $_SESSION['last_activity'] = time();
}

// ── CSRF token ────────────────────────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// ── Login rate limiting ───────────────────────────────────────────────────────
// Was data/login-attempts.json, which was rewritten in full on every failed
// login and kept visitor IP addresses inside the web root.
function isRateLimited(PDO $pdo, string $ip): bool {
    $st = $pdo->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE ip = ? AND success = 0 AND attempted_at > (NOW() - INTERVAL 5 MINUTE)'
    );
    $st->execute([$ip]);
    return (int) $st->fetchColumn() >= 5;
}

function recordAttempt(PDO $pdo, string $ip, ?string $username, bool $success): void {
    $pdo->prepare('INSERT INTO login_attempts (ip, username, success) VALUES (?, ?, ?)')
        ->execute([$ip, $username, $success ? 1 : 0]);

    if ($success) {
        // A correct password clears the failure streak for that address.
        $pdo->prepare('DELETE FROM login_attempts WHERE ip = ? AND success = 0')->execute([$ip]);
    }

    // Occasional cleanup so the table cannot grow without bound.
    if (random_int(1, 20) === 1) {
        $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 30 DAY)');
    }
}

$pages = [
    'index'                  => 'Home Page',
    'about'                  => 'About Page',
    'good-governance'        => 'Good Governance',
    'accreditation-taskforce'=> 'Accreditation Taskforce',
    'exhibit'                => 'Exhibit Page',
    'certificate'            => 'Certificate of Authenticity',
    'bsme-program'           => 'BSME Program',
    'bsme-compliance'        => 'BSME Compliance',
    'bsee-program'           => 'BSEE Program',
    'bsee-compliance'        => 'BSEE Compliance',
    'bsece-program'          => 'BSECE Program',
    'bsece-compliance'       => 'BSECE Compliance',
    'bseden-program'         => 'BSEDEN Program',
    'bseden-compliance'      => 'BSEDEN Compliance',
    'bsba-hrm-program'       => 'BSBA-HRM Program',
    'bsba-hrm-compliance'    => 'BSBA-HRM Compliance',
    'footer'                 => 'Footer',
];
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cms_password'])) {
    $username = trim((string) ($_POST['cms_username'] ?? ''));
    $password = (string) $_POST['cms_password'];

    try {
        $authDb = cms_db();
    } catch (Throwable $e) {
        error_log('admin login: ' . $e->getMessage());
        $authDb     = null;
        $loginError = 'The database is unavailable, so signing in is not possible right now.';
    }

    if ($authDb !== null) {
        if (isRateLimited($authDb, $ip)) {
            $loginError = 'Too many failed attempts. Please wait a few minutes and try again.';
        } else {
            $st = $authDb->prepare('SELECT * FROM users WHERE username = ? AND is_active = 1');
            $st->execute([$username]);
            $user = $st->fetch();

            if ($user) {
                $valid = password_verify($password, $user['password_hash']);
            } else {
                // Check against a throwaway hash so an unknown username costs the
                // same time as a wrong password. Without this, response timing
                // reveals which accounts exist.
                password_verify($password, DUMMY_HASH);
                $valid = false;
            }

            if ($valid) {
                recordAttempt($authDb, $ip, $username, true);
                $authDb->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')
                       ->execute([$user['id']]);

                session_regenerate_id(true);
                $_SESSION['cms_auth']      = true;
                $_SESSION['cms_user']      = $user['username'];
                $_SESSION['cms_name']      = $user['display_name'];
                $_SESSION['last_activity'] = time();
                $_SESSION['csrf_token']    = bin2hex(random_bytes(32));
                $csrfToken = $_SESSION['csrf_token'];
                header('Location: admin.php');
                exit;
            }

            recordAttempt($authDb, $ip, $username !== '' ? $username : null, false);
            // The same message either way, so the form never confirms a username.
            $loginError = 'Incorrect username or password.';
        }
    }
}

if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    header('Location: admin.php');
    exit;
}

$isAuth = !empty($_SESSION['cms_auth']);

function loadJson(string $key): array {
    // Database first; the JSON mirror in data/ is only a fallback for when the
    // database is unreachable, so the panel still opens instead of erroring.
    try {
        $st = cms_db()->prepare('SELECT content FROM pages WHERE page_key = ?');
        $st->execute([$key]);
        $raw = $st->fetchColumn();
        if ($raw !== false) return json_decode($raw, true) ?? [];
    } catch (Throwable $e) {
        error_log('admin loadJson: ' . $e->getMessage());
    }
    $path = CMS_DATA_DIR . $key . '.json';
    if (!file_exists($path)) return [];
    return json_decode(file_get_contents($path), true) ?? [];
}

/** Current version of every page, so a save can detect a concurrent edit. */
function loadVersions(): array {
    try {
        $out = [];
        foreach (cms_db()->query('SELECT page_key, version FROM pages') as $r) {
            $out[$r['page_key']] = (int) $r['version'];
        }
        return $out;
    } catch (Throwable $e) {
        error_log('admin loadVersions: ' . $e->getMessage());
        return [];
    }
}

?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>CMS Admin — PUP Maragondon</title>
<link rel="icon" href="assets/images/logo.png" />
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
<style>
/* ── Reset & Base ──────────────────────────────────────────── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
:root {
  --maroon:    #800000;
  --maroon-d:  #5c0000;
  --gold:      #FFD700;
  --gold-d:    #c8a200;
  --bg:        #f4f5f8;
  --bg2:       #ffffff;
  --bg3:       #f0f1f5;
  --bg4:       #e5e7ed;
  --border:    rgba(0,0,0,0.09);
  --text:      #1c1c2e;
  --text-muted:#6b7280;
  --green:     #16a34a;
  --red:       #dc2626;
  --radius:    10px;
  --sidebar-w: 252px;
  --shadow:    0 1px 3px rgba(0,0,0,0.05), 0 4px 14px rgba(0,0,0,0.06);
}
html, body { height: 100%; }
body { font-family: 'Inter', sans-serif; background: var(--bg); color: var(--text); font-size: 14px; line-height: 1.6; }

/* ── Login ─────────────────────────────────────────────────── */
.login-wrap {
  min-height: 100vh; display: flex; align-items: center; justify-content: center;
  background: linear-gradient(145deg, #f5eded 0%, #fafafa 50%, #edeef5 100%);
}
.login-card {
  background: #fff; border: 1px solid var(--border); border-radius: 20px;
  padding: 48px 40px; width: 100%; max-width: 400px; text-align: center;
  box-shadow: 0 8px 40px rgba(128,0,0,0.1), 0 2px 8px rgba(0,0,0,0.05);
}
.login-logo { width: 72px; margin-bottom: 14px; }
.login-card h1 { font-size: 1.35rem; font-weight: 700; margin-bottom: 4px; }
.login-card p  { color: var(--text-muted); font-size: 0.84rem; margin-bottom: 26px; }
.login-badge {
  display: inline-block; background: rgba(128,0,0,0.07); border: 1px solid rgba(128,0,0,0.18);
  color: var(--maroon); font-size: 0.68rem; font-weight: 700; letter-spacing: 1.5px;
  text-transform: uppercase; padding: 4px 12px; border-radius: 50px; margin-bottom: 22px;
}
.login-input {
  width: 100%; padding: 11px 15px; background: var(--bg3); border: 1.5px solid var(--border);
  border-radius: var(--radius); color: var(--text); font-size: 0.95rem; font-family: inherit;
  margin-bottom: 12px; outline: none; transition: border-color .2s, box-shadow .2s;
}
.login-input:focus { border-color: var(--maroon); box-shadow: 0 0 0 3px rgba(128,0,0,0.08); }
.login-btn {
  width: 100%; padding: 12px; background: var(--maroon); border: none; border-radius: var(--radius);
  color: #fff; font-size: 0.95rem; font-weight: 700; cursor: pointer; font-family: inherit;
  transition: background .2s, transform .15s;
}
.login-btn:hover  { background: var(--maroon-d); }
.login-btn:active { transform: scale(0.98); }
.login-error { background: #fef2f2; border: 1px solid #fecaca; color: #dc2626; padding: 10px 14px; border-radius: 8px; font-size: 0.84rem; margin-bottom: 12px; }

/* ── Layout ────────────────────────────────────────────────── */
.admin-layout { display: flex; height: 100vh; overflow: hidden; }

/* Sidebar */
.sidebar {
  width: var(--sidebar-w); background: var(--maroon);
  display: flex; flex-direction: column; flex-shrink: 0; overflow-y: auto;
}
.sidebar-brand {
  padding: 18px 16px 14px; border-bottom: 1px solid rgba(255,255,255,0.12);
  display: flex; align-items: center; gap: 10px; background: rgba(0,0,0,0.18); flex-shrink: 0;
}
.sidebar-brand img { width: 34px; }
.sidebar-brand-text { line-height: 1.2; }
.sidebar-brand-text strong { display: block; font-size: 0.78rem; font-weight: 700; color: #FFD700; }
.sidebar-brand-text span   { font-size: 0.64rem; color: rgba(255,255,255,0.55); }

.sidebar-section {
  padding: 16px 16px 4px; font-size: 0.6rem; font-weight: 700;
  letter-spacing: 2px; text-transform: uppercase; color: rgba(255,255,255,0.38);
}
.sidebar-nav { list-style: none; padding: 0 8px 4px; }
.sidebar-nav li a {
  display: flex; align-items: center; gap: 9px; padding: 7px 10px; border-radius: 7px;
  color: rgba(255,255,255,0.74); text-decoration: none; font-size: 0.83rem; font-weight: 500;
  transition: background .15s, color .15s; white-space: nowrap; overflow: hidden;
}
.sidebar-nav li a:hover         { background: rgba(255,255,255,0.1); color: #fff; }
.sidebar-nav li a.active        { background: rgba(255,255,255,0.17); color: #FFD700; font-weight: 600; }
.sidebar-nav li a i             { width: 15px; text-align: center; font-size: 0.77rem; flex-shrink: 0; }
.sidebar-divider { height: 1px; background: rgba(255,255,255,0.1); margin: 5px 14px; }
.sidebar-footer { padding: 8px 8px 14px; border-top: 1px solid rgba(255,255,255,0.12); margin-top: auto; flex-shrink: 0; }
.signed-in-as { display: flex; align-items: center; gap: 9px; padding: 9px 12px; font-size: 0.78rem; color: rgba(255,255,255,0.75); overflow: hidden; }
.signed-in-as span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sidebar-footer a {
  display: flex; align-items: center; gap: 8px; color: rgba(255,255,255,0.5); font-size: 0.8rem;
  text-decoration: none; padding: 7px 10px; border-radius: 7px; transition: background .15s, color .15s;
}
.sidebar-footer a:hover { background: rgba(255,255,255,0.1); color: #fca5a5; }

/* Main */
.admin-main { flex: 1; display: flex; flex-direction: column; overflow: hidden; }
.admin-topbar {
  padding: 0 24px; height: 56px; border-bottom: 1px solid var(--border);
  display: flex; align-items: center; justify-content: space-between;
  background: var(--bg2); flex-shrink: 0; box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}
.admin-topbar h2 { font-size: 0.97rem; font-weight: 700; }
.admin-topbar-actions { display: flex; gap: 10px; align-items: center; }

.save-btn {
  display: inline-flex; align-items: center; gap: 7px; padding: 8px 18px;
  background: var(--maroon); border: none; border-radius: 8px; color: #fff;
  font-size: 0.83rem; font-weight: 700; cursor: pointer; font-family: inherit;
  transition: background .2s, transform .15s; box-shadow: 0 2px 8px rgba(128,0,0,0.22);
}
.save-btn:hover   { background: var(--maroon-d); }
.save-btn:active  { transform: scale(0.97); }
.save-btn.loading { opacity: 0.7; pointer-events: none; }

.preview-btn {
  display: inline-flex; align-items: center; gap: 7px; padding: 8px 14px;
  background: var(--bg3); border: 1px solid var(--border); border-radius: 8px;
  color: var(--text-muted); font-size: 0.83rem; font-weight: 600;
  cursor: pointer; text-decoration: none; transition: background .2s, color .2s;
}
.preview-btn:hover { background: var(--bg4); color: var(--text); }

.admin-scroll { flex: 1; overflow-y: auto; padding: 24px; }

/* ── Cards / Sections ──────────────────────────────────────── */
.cms-section { background: var(--bg2); border: 1px solid var(--border); border-radius: var(--radius); margin-bottom: 16px; overflow: hidden; box-shadow: var(--shadow); }
.cms-section-header { padding: 13px 18px; border-bottom: 1px solid var(--border); display: flex; align-items: center; gap: 10px; cursor: pointer; user-select: none; transition: background .15s; }
.cms-section-header:hover { background: var(--bg3); }
.cms-section-header h3 { font-size: 0.88rem; font-weight: 700; flex: 1; }
.cms-section-header i.chevron { color: var(--text-muted); transition: transform .2s; font-size: 0.75rem; }
.cms-section-header.open i.chevron { transform: rotate(180deg); }
.cms-section-body { padding: 18px; display: none; }
.cms-section-body.open { display: block; }

/* ── Forms ─────────────────────────────────────────────────── */
.field-group { margin-bottom: 15px; }
.field-group label { display: block; font-size: 0.72rem; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.8px; margin-bottom: 5px; }
.field-group label span.hint { font-weight: 400; text-transform: none; letter-spacing: 0; color: #9ca3af; font-size: 0.69rem; margin-left: 4px; }
.cms-input, .cms-textarea, .cms-select {
  width: 100%; padding: 9px 12px; background: var(--bg3); border: 1.5px solid var(--border);
  border-radius: 8px; color: var(--text); font-size: 0.9rem; font-family: inherit;
  outline: none; transition: border-color .2s, box-shadow .2s;
}
.cms-input:focus, .cms-textarea:focus, .cms-select:focus { border-color: var(--maroon); box-shadow: 0 0 0 3px rgba(128,0,0,0.07); }
.cms-textarea { resize: vertical; min-height: 88px; line-height: 1.6; }
.cms-select { cursor: pointer; }
.two-col   { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.three-col { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 14px; }

/* ── Image preview ─────────────────────────────────────────── */
.img-field-wrap { display: flex; gap: 12px; align-items: flex-start; }
.img-preview { width: 80px; height: 60px; border-radius: 8px; background: var(--bg4); border: 1px solid var(--border); object-fit: cover; flex-shrink: 0; display: block; }
.img-preview-placeholder { width: 80px; height: 60px; border-radius: 8px; background: var(--bg3); border: 1px dashed var(--border); flex-shrink: 0; display: flex; align-items: center; justify-content: center; color: var(--text-muted); font-size: 1.2rem; }

/* ── Repeater ──────────────────────────────────────────────── */
.repeater-item { background: var(--bg3); border: 1px solid var(--border); border-radius: 8px; padding: 14px; margin-bottom: 10px; }
.repeater-item-header { display: flex; align-items: center; gap: 8px; margin-bottom: 12px; }
.repeater-item-label { font-size: 0.74rem; font-weight: 700; color: var(--maroon); text-transform: uppercase; letter-spacing: 0.8px; flex: 1; }
.btn-icon { background: none; border: none; cursor: pointer; border-radius: 6px; padding: 4px 7px; transition: background .15s, color .15s; color: var(--text-muted); font-size: 0.9rem; }
.btn-icon:hover       { background: #fee2e2; color: var(--red); }
.btn-icon.add         { color: var(--green); }
.btn-icon.add:hover   { background: #dcfce7; }
.add-row-btn {
  width: 100%; padding: 10px; border: 1.5px dashed rgba(22,163,74,0.35); background: rgba(22,163,74,0.04);
  border-radius: 8px; color: var(--green); font-size: 0.85rem; font-weight: 600; cursor: pointer;
  font-family: inherit; transition: background .2s, border-color .2s;
  display: flex; align-items: center; justify-content: center; gap: 7px;
}
.add-row-btn:hover { background: rgba(22,163,74,0.1); border-color: rgba(22,163,74,0.6); }

/* ── Toast ─────────────────────────────────────────────────── */
#toast {
  position: fixed; bottom: 24px; right: 24px; z-index: 9999;
  background: var(--text); color: #fff; border-radius: 10px;
  padding: 12px 20px; font-size: 0.84rem; font-weight: 600;
  display: flex; align-items: center; gap: 10px;
  transform: translateY(20px); opacity: 0; transition: transform .3s, opacity .3s;
  box-shadow: 0 8px 32px rgba(0,0,0,0.18);
}
#toast.show    { transform: translateY(0); opacity: 1; }
#toast.success { background: #15803d; }
#toast.error   { background: var(--red); }

/* ── Dashboard ─────────────────────────────────────────────── */
.dash-stats-row { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 12px; margin-bottom: 22px; }
.dash-stat-card { background: var(--bg2); border: 1px solid var(--border); border-radius: var(--radius); padding: 16px 18px; display: flex; align-items: center; gap: 12px; box-shadow: var(--shadow); }
.dash-stat-icon { width: 40px; height: 40px; border-radius: 9px; background: rgba(128,0,0,0.08); display: flex; align-items: center; justify-content: center; font-size: 1rem; color: var(--maroon); flex-shrink: 0; }
.dash-stat-info strong { display: block; font-size: 1.35rem; font-weight: 800; line-height: 1.1; color: var(--text); }
.dash-stat-info span   { font-size: 0.7rem; color: var(--text-muted); font-weight: 500; }

.dash-section-title { font-size: 0.75rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 1.2px; margin-bottom: 12px; margin-top: 4px; padding-bottom: 8px; border-bottom: 1px solid var(--border); }

.dash-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(195px, 1fr)); gap: 10px; margin-bottom: 26px; }
.dash-card { background: var(--bg2); border: 1px solid var(--border); border-radius: var(--radius); padding: 16px; cursor: pointer; display: flex; align-items: flex-start; gap: 12px; box-shadow: var(--shadow); transition: border-color .2s, box-shadow .2s, transform .2s; }
.dash-card:hover { border-color: var(--maroon); box-shadow: 0 4px 20px rgba(128,0,0,0.1); transform: translateY(-2px); }
.dash-card-icon { width: 34px; height: 34px; border-radius: 8px; background: rgba(128,0,0,0.08); display: flex; align-items: center; justify-content: center; font-size: 0.88rem; color: var(--maroon); flex-shrink: 0; margin-top: 2px; }
.dash-card h4 { font-size: 0.83rem; font-weight: 700; margin-bottom: 3px; }
.dash-card p  { font-size: 0.71rem; color: var(--text-muted); line-height: 1.4; }

.dash-history-card { background: var(--bg2); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; box-shadow: var(--shadow); }
.dash-history-hd { padding: 13px 18px; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; }
.dash-history-hd h3 { font-size: 0.88rem; font-weight: 700; }
.history-clear-btn { background: none; border: 1px solid var(--border); border-radius: 6px; padding: 4px 10px; color: var(--text-muted); font-size: 0.7rem; cursor: pointer; font-family: inherit; transition: background .15s, color .15s; }
.history-clear-btn:hover { background: #fee2e2; color: var(--red); border-color: #fecaca; }
.history-list { max-height: 280px; overflow-y: auto; }
.history-empty { text-align: center; padding: 28px 20px; color: var(--text-muted); font-size: 0.82rem; }
.history-empty i { font-size: 1.5rem; margin-bottom: 8px; display: block; opacity: 0.3; }
.history-item { display: flex; align-items: center; gap: 12px; padding: 10px 18px; border-bottom: 1px solid var(--border); transition: background .15s; }
.history-item:last-child { border-bottom: none; }
.history-item:hover { background: var(--bg3); }
.history-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--maroon); flex-shrink: 0; }
.history-item-name { font-size: 0.83rem; font-weight: 600; flex: 1; }
.history-item-time { font-size: 0.7rem; color: var(--text-muted); white-space: nowrap; }

.info-box { background: #fff8e1; border: 1px solid rgba(184,134,11,0.28); border-radius: 10px; padding: 13px 17px; margin-bottom: 20px; font-size: 0.83rem; color: #92400e; }
.info-box strong { color: #78350f; font-weight: 700; }

/* ── Mobile sidebar ────────────────────────────────────────── */
#admin-menu-btn { display: none; align-items: center; justify-content: center; width: 36px; height: 36px; border-radius: 8px; border: 1px solid var(--border); background: var(--bg3); color: var(--text); cursor: pointer; flex-shrink: 0; font-size: 1rem; }
#sidebar-backdrop { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.4); z-index: 800; backdrop-filter: blur(2px); }

@media (max-width: 768px) {
  .two-col, .three-col { grid-template-columns: 1fr; }
  #admin-menu-btn { display: flex; }
  .sidebar { position: fixed; top: 0; left: -270px; bottom: 0; z-index: 900; width: 260px; transition: left .3s ease; box-shadow: 4px 0 24px rgba(0,0,0,0.25); }
  .admin-layout.sidebar-open .sidebar { left: 0; }
  .admin-layout.sidebar-open #sidebar-backdrop { display: block; }
  .admin-topbar { padding: 0 14px; gap: 8px; }
  .admin-topbar h2 { font-size: 0.88rem; flex: 1; }
  .save-btn, .preview-btn { padding: 7px 12px; font-size: 0.77rem; }
  .save-btn span, .preview-btn span { display: none; }
  .admin-scroll { padding: 14px; }
}

/* ── Upload button ─────────────────────────────────────────── */
.media-upload-btn { background: var(--bg3); border: 1.5px solid var(--border); border-radius: 7px; color: var(--text-muted); cursor: pointer; padding: 0 12px; height: 40px; display: inline-flex; align-items: center; gap: 6px; font-size: 0.77rem; font-weight: 600; font-family: inherit; white-space: nowrap; flex-shrink: 0; transition: background .15s, color .15s, border-color .15s; }
.media-upload-btn:hover { background: rgba(128,0,0,0.07); border-color: var(--maroon); color: var(--maroon); }

/* ── PDF/Video field ───────────────────────────────────────── */
.pdf-field-wrap, .video-field-wrap { display: flex; gap: 7px; align-items: center; }
.pdf-field-wrap .cms-input, .video-field-wrap .cms-input { flex: 1; }
.field-type-ico { width: 40px; height: 40px; background: var(--bg3); border: 1px solid var(--border); border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 1.05rem; flex-shrink: 0; }
.field-type-ico.pdf   { color: #dc2626; }
.field-type-ico.video { color: #2563eb; }

/* ── Media Picker modal ────────────────────────────────────── */
#media-picker-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 10000; display: flex; align-items: center; justify-content: center; padding: 20px; opacity: 0; visibility: hidden; transition: opacity .25s, visibility .25s; backdrop-filter: blur(4px); }
#media-picker-overlay.open { opacity: 1; visibility: visible; }
.media-picker { background: var(--bg2); border: 1px solid var(--border); border-radius: 16px; width: 100%; max-width: 820px; max-height: 86vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 24px 60px rgba(0,0,0,0.16); transform: scale(0.94) translateY(16px); transition: transform .25s; }
#media-picker-overlay.open .media-picker { transform: scale(1) translateY(0); }
.media-picker-hd { padding: 14px 18px; border-bottom: 1px solid var(--border); display: flex; align-items: center; gap: 10px; flex-shrink: 0; background: linear-gradient(135deg, var(--maroon-d), var(--maroon)); }
.media-picker-hd h3 { font-size: 0.92rem; font-weight: 700; flex: 1; color: white; }
.media-picker-close { background: rgba(255,255,255,0.15); border: none; cursor: pointer; color: white; width: 30px; height: 30px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 0.85rem; transition: background .2s, transform .2s; }
.media-picker-close:hover { background: rgba(255,255,255,0.3); transform: rotate(90deg); }
.mp-tabs { display: flex; padding: 10px 18px 0; border-bottom: 1px solid var(--border); flex-shrink: 0; }
.mp-tab { background: none; border: none; border-bottom: 2px solid transparent; padding: 6px 14px; color: var(--text-muted); font-size: 0.8rem; font-weight: 600; cursor: pointer; font-family: inherit; transition: color .15s; margin-bottom: -1px; }
.mp-tab.active { color: var(--maroon); border-bottom-color: var(--maroon); }
.mp-tab:hover:not(.active) { color: var(--text); }
.media-dz { margin: 14px 18px 0; border: 2px dashed var(--border); border-radius: 10px; padding: 18px; text-align: center; color: var(--text-muted); transition: border-color .2s, background .2s; position: relative; flex-shrink: 0; }
.media-dz.drag-over { border-color: var(--maroon); background: rgba(128,0,0,0.04); }
.media-dz input[type=file] { position: absolute; inset: 0; opacity: 0; cursor: pointer; width: 100%; height: 100%; }
.media-dz i { font-size: 1.5rem; margin-bottom: 5px; display: block; color: var(--maroon); opacity: .7; }
.media-dz p { font-size: 0.8rem; margin-bottom: 8px; }
.media-dz-btn { display: inline-flex; align-items: center; gap: 6px; padding: 6px 14px; background: var(--maroon); border: none; border-radius: 7px; color: white; font-size: 0.78rem; font-weight: 700; font-family: inherit; pointer-events: none; }
#mp-prog-wrap { padding: 8px 18px 0; flex-shrink: 0; }
#mp-prog-track { height: 5px; background: var(--bg4); border-radius: 99px; overflow: hidden; }
#mp-prog-bar   { height: 100%; background: linear-gradient(90deg,var(--maroon),var(--gold-d)); border-radius: 99px; transition: width .2s; width: 0; }
#mp-prog-lbl   { font-size: 0.7rem; color: var(--text-muted); margin-top: 3px; }
.mp-lib-wrap { flex: 1; overflow-y: auto; padding: 10px 18px 18px; }
.mp-lib-hd { font-size: 0.65rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 1px; margin-bottom: 10px; }
.media-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(108px, 1fr)); gap: 8px; }
.media-item { background: var(--bg3); border: 2px solid var(--border); border-radius: 8px; overflow: hidden; cursor: pointer; transition: border-color .15s, transform .15s; position: relative; }
.media-item:hover { border-color: var(--maroon); transform: translateY(-2px); }
.media-item img { width: 100%; aspect-ratio: 1; object-fit: cover; display: block; }
.media-item-ico { width: 100%; aspect-ratio: 1; display: flex; align-items: center; justify-content: center; font-size: 1.8rem; }
.media-item-ico.pdf   { color: #dc2626; }
.media-item-ico.video { color: #2563eb; }
.media-item-nm { font-size: 0.6rem; padding: 4px 6px; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.media-item-use { position: absolute; inset: 0; background: rgba(128,0,0,0.86); display: flex; align-items: center; justify-content: center; opacity: 0; transition: opacity .15s; font-size: 0.78rem; font-weight: 700; color: white; border-radius: 6px; }
.media-item:hover .media-item-use { opacity: 1; }
.media-empty { text-align: center; padding: 28px 20px; color: var(--text-muted); font-size: 0.82rem; }
.media-empty i { font-size: 1.8rem; margin-bottom: 8px; display: block; opacity: 0.3; }

/* ── Media Library page ────────────────────────────────────── */
.ml-page-hd { display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; }
.ml-page-hd h3 { font-size: 1rem; font-weight: 700; }
.ml-tabs-row { display: flex; gap: 8px; margin-bottom: 18px; flex-wrap: wrap; }
.ml-tab-btn { padding: 7px 16px; background: var(--bg2); border: 1.5px solid var(--border); border-radius: 8px; color: var(--text-muted); font-size: 0.79rem; font-weight: 600; cursor: pointer; font-family: inherit; transition: background .15s, color .15s, border-color .15s; }
.ml-tab-btn.active { background: rgba(128,0,0,0.08); border-color: var(--maroon); color: var(--maroon); }
.ml-tab-btn:hover:not(.active) { background: var(--bg3); color: var(--text); }
.ml-tab-btn.recycle-tab { color: var(--red); border-color: rgba(220,38,38,0.25); }
.ml-tab-btn.recycle-tab.active { background: #fef2f2; border-color: var(--red); }
.ml-tab-btn.recycle-tab:hover:not(.active) { background: #fef2f2; }
.ml-big-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(168px, 1fr)); gap: 14px; }
.ml-big-item { background: var(--bg2); border: 1px solid var(--border); border-radius: 10px; overflow: hidden; box-shadow: var(--shadow); }
.ml-big-item img { width: 100%; aspect-ratio: 4/3; object-fit: cover; display: block; }
.ml-big-item-ico { width: 100%; aspect-ratio: 4/3; display: flex; align-items: center; justify-content: center; font-size: 2.4rem; background: var(--bg3); }
.ml-big-item-ico.pdf   { color: #dc2626; }
.ml-big-item-ico.video { color: #2563eb; }
.ml-big-item-info { padding: 10px; }
.ml-big-item-name { font-size: 0.71rem; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-bottom: 2px; }
.ml-big-item-meta { font-size: 0.63rem; color: var(--text-muted); margin-bottom: 8px; }
.ml-item-actions { display: flex; gap: 5px; }
.ml-copy-btn { flex: 1; padding: 5px; background: var(--bg3); border: 1px solid var(--border); border-radius: 6px; color: var(--text-muted); font-size: 0.68rem; cursor: pointer; font-family: inherit; transition: background .15s, color .15s; }
.ml-copy-btn:hover { background: rgba(128,0,0,0.08); color: var(--maroon); border-color: rgba(128,0,0,0.2); }
.ml-archive-btn { padding: 5px 8px; background: var(--bg3); border: 1px solid var(--border); border-radius: 6px; color: var(--text-muted); font-size: 0.7rem; cursor: pointer; font-family: inherit; transition: background .15s, color .15s, border-color .15s; white-space: nowrap; }
.ml-archive-btn:hover { background: #fff7ed; color: #c2410c; border-color: #fed7aa; }
.ml-upzone { background: var(--bg2); border: 2px dashed var(--border); border-radius: 10px; padding: 26px 20px; text-align: center; margin-bottom: 18px; transition: border-color .2s, background .2s; position: relative; }
.ml-upzone:hover, .ml-upzone.drag-over { border-color: var(--maroon); background: rgba(128,0,0,0.03); }
.ml-upzone input[type=file] { position: absolute; inset: 0; opacity: 0; cursor: pointer; width: 100%; height: 100%; }
.ml-upzone i { font-size: 2rem; color: var(--maroon); margin-bottom: 8px; display: block; opacity: 0.55; }
.ml-upzone p { font-size: 0.82rem; color: var(--text-muted); }
.ml-upzone-btn { display: inline-flex; align-items: center; gap: 6px; margin-top: 10px; padding: 8px 18px; background: var(--maroon); border: none; border-radius: 7px; color: white; font-size: 0.82rem; font-weight: 700; font-family: inherit; pointer-events: none; }

/* ── ML controls ───────────────────────────────────────────── */
.ml-controls { display:flex; gap:9px; align-items:center; margin-bottom:16px; flex-wrap:wrap; }
.ml-search { flex:1; min-width:180px; padding:7px 32px 7px 12px; border:1.5px solid var(--border); border-radius:8px; font-size:.82rem; font-family:inherit; background:var(--bg2); color:var(--text); outline:none; }
.ml-search:focus { border-color:var(--maroon); }
.ml-search-wrap { position:relative; flex:1; min-width:180px; }
.ml-search-wrap i { position:absolute; right:10px; top:50%; transform:translateY(-50%); color:var(--text-muted); font-size:.75rem; pointer-events:none; }
.ml-sort-sel { padding:7px 10px; border:1.5px solid var(--border); border-radius:8px; font-size:.79rem; font-family:inherit; background:var(--bg2); color:var(--text); cursor:pointer; outline:none; }
.ml-sort-sel:focus { border-color:var(--maroon); }
.ml-view-btns { display:flex; border:1.5px solid var(--border); border-radius:8px; overflow:hidden; flex-shrink:0; }
.ml-view-btn { padding:6px 11px; background:transparent; border:none; font-size:.8rem; color:var(--text-muted); cursor:pointer; transition:background .15s,color .15s; }
.ml-view-btn.active { background:var(--maroon); color:#fff; }

/* ── Thumbnail hover overlay ──────────────────────────────── */
.ml-thumb-wrap { position:relative; cursor:pointer; overflow:hidden; }
.ml-thumb-overlay { position:absolute; inset:0; background:rgba(0,0,0,0); display:flex; align-items:center; justify-content:center; color:#fff; font-size:1.8rem; opacity:0; transition:background .2s,opacity .2s; }
.ml-thumb-wrap:hover .ml-thumb-overlay { background:rgba(0,0,0,0.52); opacity:1; }

/* ── Unified action button ────────────────────────────────── */
.ml-action-btn { padding:5px 8px; background:var(--bg3); border:1px solid var(--border); border-radius:6px; color:var(--text-muted); font-size:.7rem; cursor:pointer; font-family:inherit; transition:background .15s,color .15s,border-color .15s; display:inline-flex; align-items:center; gap:4px; text-decoration:none; }
.ml-action-btn:hover { background:rgba(128,0,0,0.08); color:var(--maroon); border-color:rgba(128,0,0,0.2); }
.ml-action-btn.danger:hover { background:#fef2f2; color:var(--red); border-color:#fecaca; }
.ml-rename-input { width:100%; font-size:.71rem; font-weight:600; border:1.5px solid var(--maroon); border-radius:5px; padding:2px 6px; font-family:inherit; background:var(--bg2); color:var(--text); outline:none; display:block; }

/* ── List view ────────────────────────────────────────────── */
.ml-list-view { display:flex; flex-direction:column; gap:7px; }
.ml-list-item { background:var(--bg2); border:1px solid var(--border); border-radius:8px; padding:9px 14px; display:flex; align-items:center; gap:12px; transition:border-color .15s; }
.ml-list-item:hover { border-color:rgba(128,0,0,0.2); }
.ml-list-thumb { width:52px; height:38px; border-radius:6px; overflow:hidden; flex-shrink:0; cursor:pointer; background:var(--bg3); display:flex; align-items:center; justify-content:center; font-size:1.2rem; position:relative; }
.ml-list-thumb img { width:100%; height:100%; object-fit:cover; display:block; }
.ml-list-thumb.pdf { color:#dc2626; }
.ml-list-thumb.video { color:#2563eb; }
.ml-list-name { flex:1; min-width:0; font-size:.82rem; font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; cursor:default; }
.ml-list-meta { font-size:.68rem; color:var(--text-muted); flex-shrink:0; width:70px; text-align:right; }
.ml-list-actions { display:flex; gap:5px; flex-shrink:0; }

/* ── Revision history ─────────────────────────────────────── */
.hist-btn { display: inline-flex; align-items: center; gap: 7px; padding: 9px 15px; border: 1px solid var(--maroon); background: #fff; color: var(--maroon); border-radius: 8px; font-size: 0.83rem; font-weight: 600; cursor: pointer; font-family: inherit; }
.hist-btn:hover { background: #fdf2f2; }
#history-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 10001; display: flex; align-items: center; justify-content: center; padding: 20px; opacity: 0; visibility: hidden; transition: opacity .2s, visibility .2s; backdrop-filter: blur(4px); }
#history-overlay.open { opacity: 1; visibility: visible; }
.history-panel { background: #fff; border-radius: 14px; width: min(760px, 100%); max-height: 84vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 24px 60px rgba(0,0,0,0.3); }
.history-hd { display: flex; align-items: center; gap: 10px; padding: 16px 20px; background: var(--maroon); color: #fff; }
.history-hd h3 { font-size: 1rem; font-weight: 600; flex: 1; }
.history-close { background: rgba(255,255,255,0.15); border: 0; color: #fff; width: 30px; height: 30px; border-radius: 7px; cursor: pointer; font-size: 0.9rem; }
.history-close:hover { background: rgba(255,255,255,0.3); }
.history-body { overflow-y: auto; padding: 8px; }
.hist-row { display: flex; align-items: center; gap: 14px; padding: 12px 14px; border-radius: 9px; border: 1px solid #eee; margin-bottom: 7px; }
.hist-row.current { border-color: var(--maroon); background: #fdf7f7; }
.hist-v { font-weight: 700; color: var(--maroon); min-width: 78px; font-size: 0.9rem; }
.hist-badge { display: block; font-size: 0.62rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: #fff; background: var(--maroon); border-radius: 4px; padding: 1px 5px; margin-top: 3px; width: fit-content; }
.hist-meta { flex: 1; display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.hist-meta strong { font-size: 0.84rem; color: #222; font-weight: 600; }
.hist-meta span { font-size: 0.76rem; color: #777; }
.hist-meta em { font-size: 0.74rem; color: #999; font-style: italic; }
.hist-actions { display: flex; gap: 6px; flex-shrink: 0; }
.hist-actions button { padding: 6px 11px; border-radius: 7px; border: 1px solid #ddd; background: #fff; cursor: pointer; font-size: 0.76rem; font-family: inherit; color: #444; display: inline-flex; align-items: center; gap: 5px; }
.hist-actions button:hover { background: #f4f4f4; }
.hist-actions .hist-restore { border-color: var(--maroon); color: var(--maroon); font-weight: 600; }
.hist-actions .hist-restore:hover { background: var(--maroon); color: #fff; }
.hist-empty { padding: 34px; text-align: center; color: #888; font-size: 0.85rem; }
.hist-json { margin: 0; padding: 14px; background: #1e1e1e; color: #d4d4d4; font-size: 0.74rem; line-height: 1.5; border-radius: 9px; overflow: auto; max-height: 56vh; white-space: pre-wrap; word-break: break-word; }
.hist-back { margin: 0 0 10px; padding: 7px 12px; border-radius: 7px; border: 1px solid #ddd; background: #fff; cursor: pointer; font-size: 0.78rem; font-family: inherit; }

/* ── Preview modal ────────────────────────────────────────── */
#ml-preview { position:fixed; inset:0; z-index:9100; background:rgba(0,0,0,0.92); backdrop-filter:blur(10px); display:flex; align-items:center; justify-content:center; padding:20px; opacity:0; visibility:hidden; transition:opacity .25s,visibility .25s; }
#ml-preview.open { opacity:1; visibility:visible; }
.ml-preview-inner { position:relative; max-width:min(1100px,95vw); width:100%; display:flex; flex-direction:column; align-items:center; gap:14px; }
.ml-preview-img { max-width:100%; max-height:82vh; object-fit:contain; border-radius:10px; box-shadow:0 24px 64px rgba(0,0,0,0.6); display:block; }
.ml-preview-video { width:100%; max-height:80vh; border-radius:10px; background:#000; }
.ml-preview-pdf { width:100%; height:78vh; border:none; border-radius:10px; display:block; }
.ml-preview-info { color:rgba(255,255,255,0.65); font-size:.78rem; text-align:center; }
.ml-preview-bar { display:flex; align-items:center; gap:10px; }
.ml-preview-close { position:fixed; top:16px; right:20px; background:rgba(255,255,255,0.15); border:1px solid rgba(255,255,255,0.22); color:#fff; width:40px; height:40px; border-radius:50%; display:flex; align-items:center; justify-content:center; cursor:pointer; font-size:1.05rem; transition:background .2s; z-index:10; }
.ml-preview-close:hover { background:rgba(255,255,255,0.3); }
.ml-preview-nav { background:rgba(255,255,255,0.15); border:1px solid rgba(255,255,255,0.22); color:#fff; width:42px; height:42px; border-radius:50%; display:flex; align-items:center; justify-content:center; cursor:pointer; font-size:0.95rem; transition:background .2s; flex-shrink:0; }
.ml-preview-nav:hover { background:rgba(255,255,255,0.3); }
.ml-preview-nav:disabled { opacity:0.2; cursor:default; }
.ml-preview-counter { color:rgba(255,255,255,0.5); font-size:.75rem; min-width:60px; text-align:center; }

/* ── Recycle Bin ───────────────────────────────────────────── */
.recycle-item { background: var(--bg2); border: 1px solid var(--border); border-radius: 10px; padding: 14px; display: flex; align-items: center; gap: 13px; margin-bottom: 10px; box-shadow: var(--shadow); }
.recycle-thumb { width: 54px; height: 42px; border-radius: 6px; overflow: hidden; flex-shrink: 0; background: var(--bg3); display: flex; align-items: center; justify-content: center; font-size: 1.4rem; }
.recycle-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.recycle-thumb.pdf   { color: #dc2626; }
.recycle-thumb.video { color: #2563eb; }
.recycle-info { flex: 1; min-width: 0; }
.recycle-name { font-size: 0.83rem; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.recycle-orig { font-size: 0.69rem; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.recycle-days { font-size: 0.69rem; font-weight: 700; padding: 3px 9px; border-radius: 50px; white-space: nowrap; flex-shrink: 0; }
.recycle-days.urgent { background: #fee2e2; color: #dc2626; }
.recycle-days.warn   { background: #fff7ed; color: #c2410c; }
.recycle-days.ok     { background: #f0fdf4; color: #15803d; }
.recycle-actions { display: flex; gap: 6px; flex-shrink: 0; }
.restore-btn { padding: 6px 12px; background: rgba(22,163,74,0.08); border: 1px solid rgba(22,163,74,0.25); border-radius: 7px; color: var(--green); font-size: 0.75rem; font-weight: 700; cursor: pointer; font-family: inherit; transition: background .15s; white-space: nowrap; }
.restore-btn:hover { background: rgba(22,163,74,0.15); }
.delete-perm-btn { padding: 6px 12px; background: #fef2f2; border: 1px solid #fecaca; border-radius: 7px; color: var(--red); font-size: 0.75rem; font-weight: 700; cursor: pointer; font-family: inherit; transition: background .15s; white-space: nowrap; }
.delete-perm-btn:hover { background: #fee2e2; }

/* ── Save Popup ─────────────────────────────────────────────── */
#save-popup {
  position: fixed; inset: 0; z-index: 9998;
  display: flex; align-items: center; justify-content: center;
  background: rgba(0,0,0,0); pointer-events: none;
  transition: background .25s;
}
#save-popup.show {
  background: rgba(0,0,0,0.28); pointer-events: auto;
  backdrop-filter: blur(3px);
}
.sp-box {
  background: #fff; border-radius: 22px; padding: 40px 52px; text-align: center;
  box-shadow: 0 32px 80px rgba(0,0,0,0.22), 0 4px 16px rgba(0,0,0,0.08);
  border-top: 4px solid var(--maroon);
  transform: scale(0.78) translateY(24px); opacity: 0;
  transition: transform .38s cubic-bezier(0.34,1.56,0.64,1), opacity .28s ease;
  min-width: 300px; max-width: 400px; position: relative; overflow: hidden;
}
#save-popup.show .sp-box { transform: scale(1) translateY(0); opacity: 1; }
.sp-icon {
  width: 68px; height: 68px; border-radius: 50%;
  background: linear-gradient(135deg, rgba(22,163,74,0.12), rgba(22,163,74,0.06));
  border: 2px solid rgba(22,163,74,0.22);
  display: flex; align-items: center; justify-content: center;
  margin: 0 auto 18px; font-size: 2rem; color: #16a34a;
  animation: sp-pop .45s cubic-bezier(0.34,1.56,0.64,1) both;
}
@keyframes sp-pop {
  0%   { transform: scale(0); opacity: 0; }
  100% { transform: scale(1); opacity: 1; }
}
.sp-title    { font-size: 1.18rem; font-weight: 800; color: var(--text); margin-bottom: 5px; }
.sp-subtitle { font-size: 0.83rem; color: var(--text-muted); margin-bottom: 22px; line-height: 1.5; }
.sp-close-btn {
  padding: 9px 28px; background: var(--maroon); border: none; border-radius: 9px;
  color: #fff; font-size: 0.86rem; font-weight: 700; cursor: pointer; font-family: inherit;
  transition: background .2s; margin-bottom: 14px;
}
.sp-close-btn:hover { background: var(--maroon-d); }
.sp-bar-track {
  position: absolute; bottom: 0; left: 0; right: 0; height: 4px;
  background: rgba(128,0,0,0.1);
}
.sp-bar {
  height: 100%; background: var(--maroon); width: 100%;
  transform-origin: left; border-radius: 0 2px 2px 0;
}
/* ── Faculty focal picker ─────────────────────────────────── */
.fac-focal-outer { margin-top: 10px; display: flex; flex-direction: column; gap: 4px; }
.fac-focal-wrap {
  position: relative; width: 130px; height: 200px;
  border-radius: 10px; overflow: hidden; cursor: crosshair;
  border: 2px solid var(--border); user-select: none; flex-shrink: 0;
  transition: border-color .2s;
}
.fac-focal-wrap:hover { border-color: var(--maroon); }
.fac-focal-img { width: 100%; height: 100%; object-fit: cover; display: block; pointer-events: none; }
.fac-focal-dot {
  position: absolute; width: 16px; height: 16px; border-radius: 50%;
  border: 2.5px solid #fff; background: rgba(200,162,0,0.9);
  box-shadow: 0 2px 10px rgba(0,0,0,0.6); transform: translate(-50%,-50%);
  pointer-events: none; transition: left .05s, top .05s;
}
.fac-focal-label { font-size: .68rem; color: var(--text-muted); }

/* ── Batch sheet import panel ─────────────────────────────── */
.gg-batch-panel {
  margin-top: 8px; background: #fffbeb; border: 1.5px solid rgba(184,134,11,0.3);
  border-radius: 9px; padding: 13px 14px; display: none;
}
.gg-batch-panel.open { display: block; }
.gg-batch-label {
  font-size: .72rem; font-weight: 700; color: #92400e; text-transform: uppercase;
  letter-spacing: .8px; margin-bottom: 7px; display: flex; align-items: center; gap: 6px;
}
.gg-batch-textarea {
  width: 100%; min-height: 110px; padding: 9px 11px; font-size: .82rem;
  font-family: 'Inter', monospace; border: 1.5px solid rgba(184,134,11,0.35);
  border-radius: 7px; background: #fff; color: var(--text); resize: vertical;
  outline: none; line-height: 1.6;
}
.gg-batch-textarea:focus { border-color: #b45309; box-shadow: 0 0 0 3px rgba(180,83,9,.08); }
.gg-batch-hint {
  font-size: .69rem; color: #b45309; margin: 5px 0 10px; line-height: 1.6;
}
.gg-batch-hint code {
  background: rgba(184,134,11,0.12); border-radius: 3px; padding: 1px 5px;
  font-family: monospace; font-size: .68rem;
}
.gg-batch-actions { display: flex; gap: 8px; }
.gg-import-btn {
  padding: 7px 16px; background: #b45309; border: none; border-radius: 7px;
  color: #fff; font-size: .8rem; font-weight: 700; cursor: pointer;
  font-family: inherit; transition: background .15s;
  display: inline-flex; align-items: center; gap: 6px;
}
.gg-import-btn:hover { background: #92400e; }
.gg-cancel-btn {
  padding: 7px 14px; background: transparent; border: 1.5px solid rgba(184,134,11,0.35);
  border-radius: 7px; color: #b45309; font-size: .8rem; font-weight: 600;
  cursor: pointer; font-family: inherit; transition: background .15s;
}
.gg-cancel-btn:hover { background: rgba(184,134,11,0.08); }
.gg-batch-open-btn {
  margin-top: 8px; width: 100%; padding: 8px; border: 1.5px dashed rgba(180,83,9,0.35);
  background: rgba(180,83,9,0.04); border-radius: 8px; color: #b45309;
  font-size: .82rem; font-weight: 600; cursor: pointer; font-family: inherit;
  transition: background .2s, border-color .2s;
  display: flex; align-items: center; justify-content: center; gap: 7px;
}
.gg-batch-open-btn:hover { background: rgba(180,83,9,0.1); border-color: rgba(180,83,9,0.6); }
</style>
</head>
<body>

<?php if (!$isAuth): ?>
<!-- ══════════ LOGIN ══════════ -->
<div class="login-wrap">
  <div class="login-card">
    <img src="assets/images/logo.png" alt="PUP Logo" class="login-logo" onerror="this.style.display='none'" />
    <div class="login-badge">Admin Access Only</div>
    <h1>CMS Admin Panel</h1>
    <p>PUP Maragondon Campus — AACCUP Accreditation 2026</p>
    <?php if (isset($_GET['timeout'])): ?>
      <div class="login-error"><i class="fa-solid fa-clock"></i> Your session expired due to inactivity. Please sign in again.</div>
    <?php elseif (!empty($loginError)): ?>
      <div class="login-error"><i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($loginError) ?></div>
    <?php endif; ?>
    <form method="POST">
      <input type="text" name="cms_username" class="login-input" placeholder="Username" autofocus autocomplete="username" required style="margin-bottom:10px" />
      <input type="password" name="cms_password" class="login-input" placeholder="Password" autocomplete="current-password" required />
      <button type="submit" class="login-btn"><i class="fa-solid fa-lock-open"></i> &nbsp;Sign In</button>
    </form>
  </div>
</div>

<?php else: ?>
<!-- ══════════ ADMIN LAYOUT ══════════ -->
<div class="admin-layout" id="admin-layout">
<div id="sidebar-backdrop" onclick="closeAdminSidebar()"></div>

  <!-- SIDEBAR -->
  <aside class="sidebar">
    <div class="sidebar-brand">
      <img src="assets/images/logo.png" alt="PUP" onerror="this.style.display='none'" />
      <div class="sidebar-brand-text">
        <strong>PUP Maragondon</strong>
        <span>Content Manager</span>
      </div>
    </div>

    <ul class="sidebar-nav" id="sidebar-nav">

      <li style="padding:14px 16px 4px;font-size:.6rem;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:rgba(255,255,255,.38)">Overview</li>
      <li><a href="#" class="active" data-page="dashboard"><i class="fa-solid fa-gauge-high"></i> Dashboard</a></li>

      <li style="padding:14px 16px 4px;font-size:.6rem;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:rgba(255,255,255,.38)">Website Pages</li>
      <li><a href="#" data-page="index"><i class="fa-solid fa-house"></i> Home</a></li>
      <li><a href="#" data-page="about"><i class="fa-solid fa-circle-info"></i> About</a></li>
      <li><a href="#" data-page="good-governance"><i class="fa-solid fa-scale-balanced"></i> Good Governance</a></li>
      <li><a href="#" data-page="accreditation-taskforce"><i class="fa-solid fa-users-gear"></i> Accred. Taskforce</a></li>
      <li><a href="#" data-page="exhibit"><i class="fa-solid fa-folder-open"></i> Exhibit</a></li>
      <li><a href="#" data-page="certificate"><i class="fa-solid fa-certificate"></i> Certificate of Authenticity</a></li>

      <li style="padding:14px 16px 4px;font-size:.6rem;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:rgba(255,255,255,.38)">Programs</li>
      <li><a href="#" data-page="bsme-program"><i class="fa-solid fa-gear"></i> BSME</a></li>
      <li><a href="#" data-page="bsee-program"><i class="fa-solid fa-bolt"></i> BSEE</a></li>
      <li><a href="#" data-page="bsece-program"><i class="fa-solid fa-microchip"></i> BSECE</a></li>
      <li><a href="#" data-page="bseden-program"><i class="fa-solid fa-book-open"></i> BSEDEN</a></li>
      <li><a href="#" data-page="bsba-hrm-program"><i class="fa-solid fa-briefcase"></i> BSBA-HRM</a></li>

      <li style="padding:14px 16px 4px;font-size:.6rem;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:rgba(255,255,255,.38)">Compliance Reports</li>
      <li><a href="#" data-page="bsme-compliance"><i class="fa-solid fa-clipboard-check"></i> BSME</a></li>
      <li><a href="#" data-page="bsee-compliance"><i class="fa-solid fa-clipboard-check"></i> BSEE</a></li>
      <li><a href="#" data-page="bsece-compliance"><i class="fa-solid fa-clipboard-check"></i> BSECE</a></li>
      <li><a href="#" data-page="bseden-compliance"><i class="fa-solid fa-clipboard-check"></i> BSEDEN</a></li>
      <li><a href="#" data-page="bsba-hrm-compliance"><i class="fa-solid fa-clipboard-check"></i> BSBA-HRM</a></li>

      <li style="padding:14px 16px 4px;font-size:.6rem;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:rgba(255,255,255,.38)">Recommendations</li>
      <li><a href="#" data-page="recommendations"><i class="fa-solid fa-star"></i> Recommendations</a></li>

      <li style="padding:14px 16px 4px;font-size:.6rem;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:rgba(255,255,255,.38)">Site Settings</li>
      <li><a href="#" data-page="footer"><i class="fa-solid fa-shoe-prints fa-rotate-270"></i> Footer</a></li>

      <li style="padding:14px 16px 4px;font-size:.6rem;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:rgba(255,255,255,.38)">Files &amp; Media</li>
      <li><a href="#" data-page="media"><i class="fa-solid fa-photo-film"></i> Media Library</a></li>

    </ul>

    <div class="sidebar-footer">
      <div class="signed-in-as">
        <i class="fa-solid fa-user"></i>
        <span><?= htmlspecialchars($_SESSION['cms_name'] ?? $_SESSION['cms_user'] ?? 'Signed in', ENT_QUOTES) ?></span>
      </div>
      <a href="?logout=1"><i class="fa-solid fa-right-from-bracket"></i> Sign Out</a>
    </div>
  </aside>

  <!-- MAIN -->
  <div class="admin-main">
    <div class="admin-topbar">
      <button id="admin-menu-btn" onclick="toggleAdminSidebar()" aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
      <h2 id="topbar-title">Dashboard</h2>
      <div class="admin-topbar-actions">
        <a href="index.php" id="preview-link" class="preview-btn" target="_blank"><i class="fa-solid fa-eye"></i> <span>Preview</span></a>
        <button class="hist-btn" id="hist-btn" onclick="openHistory()" style="display:none" title="Revision history">
          <i class="fa-solid fa-clock-rotate-left"></i> <span>History</span>
        </button>
        <button class="save-btn" id="save-btn" onclick="saveCurrentPage()" style="display:none">
          <i class="fa-solid fa-floppy-disk"></i> <span>Save Changes</span>
        </button>
      </div>
    </div>
    <div class="admin-scroll" id="admin-scroll"></div>
  </div>
</div>

<!-- TOAST -->
<div id="toast"></div>

<!-- SAVE POPUP -->
<div id="save-popup" onclick="closeSavePopup()">
  <div class="sp-box" onclick="event.stopPropagation()">
    <div class="sp-icon"><i class="fa-solid fa-check"></i></div>
    <div class="sp-title">Changes Saved!</div>
    <div class="sp-subtitle" id="sp-subtitle">Your changes have been saved<br>and are now live on the site.</div>
    <button class="sp-close-btn" onclick="closeSavePopup()">Got it</button>
    <div class="sp-bar-track"><div class="sp-bar" id="sp-bar"></div></div>
  </div>
</div>

<!-- MEDIA PICKER MODAL -->
<!-- REVISION HISTORY -->
<div id="history-overlay" onclick="if(event.target===this)closeHistory()">
  <div class="history-panel">
    <div class="history-hd">
      <i class="fa-solid fa-clock-rotate-left" style="color:#FFD700"></i>
      <h3 id="history-title">Revision History</h3>
      <button class="history-close" onclick="closeHistory()"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="history-body" id="history-body"></div>
  </div>
</div>

<div id="media-picker-overlay" onclick="if(event.target===this)closeMediaPicker()">
  <div class="media-picker">
    <div class="media-picker-hd">
      <i class="fa-solid fa-photo-film" style="color:#FFD700"></i>
      <h3>Media Library — Upload or Select</h3>
      <button class="media-picker-close" onclick="closeMediaPicker()"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="mp-tabs">
      <button class="mp-tab active" data-tab="all"    onclick="switchMpTab('all')">All</button>
      <button class="mp-tab"        data-tab="images" onclick="switchMpTab('images')">Images</button>
      <button class="mp-tab"        data-tab="pdfs"   onclick="switchMpTab('pdfs')">PDFs</button>
      <button class="mp-tab"        data-tab="videos" onclick="switchMpTab('videos')">Videos</button>
    </div>
    <div class="media-dz" id="mp-drop-zone"
      ondrop="handleMpDrop(event)" ondragover="mpDragOver(event)" ondragleave="mpDragLeave(event)">
      <input type="file" id="mp-file-input" accept="image/*,.pdf,video/mp4,video/webm"
        onchange="mpFileChosen(this)" />
      <i class="fa-solid fa-cloud-arrow-up"></i>
      <p>Drag &amp; drop a file, or click to browse</p>
      <span class="media-dz-btn"><i class="fa-solid fa-folder-open"></i> Browse Files</span>
    </div>
    <div id="mp-prog-wrap" hidden>
      <div id="mp-prog-track"><div id="mp-prog-bar"></div></div>
      <div id="mp-prog-lbl">Uploading…</div>
    </div>
    <div class="mp-lib-wrap">
      <div class="mp-lib-hd">Uploaded Files — click to use</div>
      <div id="mp-grid"><div class="media-empty"><i class="fa-solid fa-spinner fa-spin"></i><p>Loading…</p></div></div>
    </div>
  </div>
</div>

<script>
// ── CSRF token (server-issued, session-bound) ──────────────────────────────────
const CSRF_TOKEN = '<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>';

// ── State ─────────────────────────────────────────────────────────────────────
let currentPage = 'dashboard';
let pageData    = {};

// ── Mobile sidebar ────────────────────────────────────────────────────────────
function toggleAdminSidebar() { document.getElementById('admin-layout').classList.toggle('sidebar-open'); }
function closeAdminSidebar()  { document.getElementById('admin-layout').classList.remove('sidebar-open'); }

// Pre-load all JSON
const allData = <?php
  $out = [];
  foreach (array_keys($pages) as $k) $out[$k] = loadJson($k);
  echo json_encode($out, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE);
?>;

// Version each page was loaded at. Sent back on save so the server can reject
// a write that would overwrite someone else's newer changes.
const pageVersions = <?= json_encode(loadVersions(), JSON_HEX_TAG) ?>;

const pageLinks = {
  'index':                   'index.php',
  'about':                   'about.php',
  'good-governance':         'good-governance.php',
  'accreditation-taskforce': 'accreditation-taskforce.php',
  'exhibit':                 'exhibit.php',
  'certificate':             'certificate.php',
  'bsme-program':        'bsme-program.php',
  'bsme-compliance':     'bsme-compliance.php',
  'bsee-program':        'bsee-program.php',
  'bsee-compliance':     'bsee-compliance.php',
  'bsece-program':       'bsece-program.php',
  'bsece-compliance':    'bsece-compliance.php',
  'bseden-program':      'bseden-program.php',
  'bseden-compliance':   'bseden-compliance.php',
  'bsba-hrm-program':    'bsba-hrm-program.php',
  'bsba-hrm-compliance': 'bsba-hrm-compliance.php',
  'recommendations':     'recommendations.php',
};

const pageTitles = {
  dashboard:'Dashboard', index:'Home Page', about:'About Page',
  'good-governance':'Good Governance', 'accreditation-taskforce':'Accreditation Taskforce',
  exhibit:'Exhibit Page',
  certificate:'Certificate of Authenticity',
  'bsme-program':'BSME Program',      'bsme-compliance':'BSME Compliance',
  'bsee-program':'BSEE Program',      'bsee-compliance':'BSEE Compliance',
  'bsece-program':'BSECE Program',    'bsece-compliance':'BSECE Compliance',
  'bseden-program':'BSEDEN Program',  'bseden-compliance':'BSEDEN Compliance',
  'bsba-hrm-program':'BSBA-HRM Program', 'bsba-hrm-compliance':'BSBA-HRM Compliance',
  recommendations:'Recommendations',
  footer:'Footer', media:'Media Library',
};

// ── Navigation ────────────────────────────────────────────────────────────────
document.getElementById('sidebar-nav').addEventListener('click', function(e) {
  const link = e.target.closest('a[data-page]');
  if (!link) return;
  e.preventDefault();
  document.querySelectorAll('.sidebar-nav a').forEach(a => a.classList.remove('active'));
  link.classList.add('active');
  if (window.innerWidth <= 768) closeAdminSidebar();
  loadPage(link.dataset.page);
});

function loadPage(page) {
  currentPage = page;
  document.getElementById('topbar-title').textContent = pageTitles[page] || page;
  const saveBtn     = document.getElementById('save-btn');
  const previewLink = document.getElementById('preview-link');
  if (page === 'dashboard') {
    saveBtn.style.display     = 'none';
    previewLink.style.display = '';
    previewLink.href = 'index.php';
    renderDashboard();
  } else if (page === 'media') {
    saveBtn.style.display     = 'none';
    previewLink.style.display = 'none';
    renderMediaLibrary();
  } else if (page === 'recommendations') {
    saveBtn.style.display     = 'none';
    previewLink.style.display = '';
    previewLink.href = 'recommendations.php';
    renderRecommendations();
  } else {
    saveBtn.style.display     = 'inline-flex';
    previewLink.style.display = '';
    previewLink.href = pageLinks[page] || '#';
    pageData = JSON.parse(JSON.stringify(allData[page] || {}));
    renderPage(page);
  }
  // History is offered wherever Save is.
  document.getElementById('hist-btn').style.display = saveBtn.style.display;
}

// ── Dashboard ─────────────────────────────────────────────────────────────────
function renderDashboard() {
  const history = getHistory();
  const cards = [
    { page:'index',                   icon:'fa-house',           label:'Home Page',               desc:'Hero, stats, director, programs, facilities, videos' },
    { page:'about',                   icon:'fa-circle-info',     label:'About Page',              desc:'History, VMV, timeline, leadership, affiliations' },
    { page:'good-governance',         icon:'fa-scale-balanced',  label:'Good Governance',         desc:'Transparency documents by category' },
    { page:'accreditation-taskforce', icon:'fa-users-gear',      label:'Accreditation Taskforce', desc:'Survey info, committees, member profiles' },
    { page:'exhibit',                 icon:'fa-folder-open',     label:'Exhibit Page',            desc:'NPC spotlight, exhibit cards' },
    { page:'certificate',             icon:'fa-certificate',     label:'Certificate of Authenticity', desc:'Certificate PDFs with automatic previews' },
    { page:'bsme-program',       icon:'fa-gear',            label:'BSME Program',       desc:'Hero, gallery, alumni, faculty' },
    { page:'bsee-program',       icon:'fa-bolt',            label:'BSEE Program',       desc:'Hero, gallery, alumni, faculty' },
    { page:'bsece-program',      icon:'fa-microchip',       label:'BSECE Program',      desc:'Hero, gallery, alumni, faculty' },
    { page:'bseden-program',     icon:'fa-book-open',       label:'BSEDEN Program',     desc:'Hero, gallery, alumni, faculty' },
    { page:'bsba-hrm-program',   icon:'fa-briefcase',       label:'BSBA-HRM Program',   desc:'Hero, gallery, alumni, faculty' },
    { page:'bsme-compliance',    icon:'fa-clipboard-check', label:'BSME Compliance',    desc:'10 area cards with PDF links' },
    { page:'bsee-compliance',    icon:'fa-clipboard-check', label:'BSEE Compliance',    desc:'10 area cards with PDF links' },
    { page:'bsece-compliance',   icon:'fa-clipboard-check', label:'BSECE Compliance',   desc:'10 area cards with PDF links' },
    { page:'bseden-compliance',  icon:'fa-clipboard-check', label:'BSEDEN Compliance',  desc:'10 area cards with PDF links' },
    { page:'bsba-hrm-compliance',icon:'fa-clipboard-check', label:'BSBA-HRM Compliance',desc:'10 area cards with PDF links' },
  ];

  const historyHTML = !history.length
    ? `<div class="history-empty"><i class="fa-solid fa-clock-rotate-left"></i><p>No saves recorded yet.<br>Every time you save a page, it will appear here.</p></div>`
    : history.map(h => {
        const d = new Date(h.time);
        const t = d.toLocaleDateString('en-PH',{month:'short',day:'numeric',year:'numeric'}) + ' · ' + d.toLocaleTimeString('en-PH',{hour:'2-digit',minute:'2-digit'});
        return `<div class="history-item"><div class="history-dot"></div><span class="history-item-name">${h.pageName}</span><span class="history-item-time">${t}</span></div>`;
      }).join('');

  document.getElementById('admin-scroll').innerHTML = `
    <div class="info-box"><strong>Welcome!</strong> Select a page from the sidebar or click a card below to begin editing. Changes save directly to the live site.</div>
    <div class="dash-stats-row">
      <div class="dash-stat-card"><div class="dash-stat-icon"><i class="fa-solid fa-file-lines"></i></div><div class="dash-stat-info"><strong>15</strong><span>Managed Pages</span></div></div>
      <div class="dash-stat-card"><div class="dash-stat-icon"><i class="fa-solid fa-graduation-cap"></i></div><div class="dash-stat-info"><strong>5</strong><span>Programs</span></div></div>
      <div class="dash-stat-card"><div class="dash-stat-icon"><i class="fa-solid fa-clock-rotate-left"></i></div><div class="dash-stat-info"><strong>${history.length}</strong><span>Recent Saves</span></div></div>
      <div class="dash-stat-card" style="cursor:pointer" onclick="clickPage('media')"><div class="dash-stat-icon"><i class="fa-solid fa-photo-film"></i></div><div class="dash-stat-info"><strong style="font-size:.95rem;color:var(--maroon)">Open →</strong><span>Media Library</span></div></div>
    </div>
    <p class="dash-section-title">Quick Access</p>
    <div class="dash-grid">
      ${cards.map(c=>`<div class="dash-card" onclick="clickPage('${c.page}')"><div class="dash-card-icon"><i class="fa-solid ${c.icon}"></i></div><div><h4>${c.label}</h4><p>${c.desc}</p></div></div>`).join('')}
    </div>
    <div class="dash-history-card">
      <div class="dash-history-hd">
        <h3><i class="fa-solid fa-clock-rotate-left" style="color:var(--maroon);margin-right:8px"></i>Change History</h3>
        ${history.length ? `<button class="history-clear-btn" onclick="clearHistory()"><i class="fa-solid fa-trash-can"></i> Clear</button>` : ''}
      </div>
      <div class="history-list">${historyHTML}</div>
    </div>`;
}

function clickPage(page) {
  const link = document.querySelector(`[data-page="${page}"]`);
  if (link) link.click();
}

// ── Page Router ───────────────────────────────────────────────────────────────
function renderPage(page) {
  const render = {
    index:                     renderIndex,
    about:                     renderAbout,
    'good-governance':         renderGoodGovernance,
    'accreditation-taskforce': renderAccredTaskforce,
    exhibit:                   renderExhibit,
    certificate:               renderCertificate,
    'bsme-program':            renderBsmeProgram,
    'bsme-compliance':         renderBsmeCompliance,
    'bsee-program':            renderBsmeProgram,
    'bsee-compliance':         renderBsmeCompliance,
    'bsece-program':           renderBsmeProgram,
    'bsece-compliance':        renderBsmeCompliance,
    'bseden-program':          renderBsmeProgram,
    'bseden-compliance':       renderBsmeCompliance,
    'bsba-hrm-program':        renderBsmeProgram,
    'bsba-hrm-compliance':     renderBsmeCompliance,
    recommendations:           renderRecommendations,
    footer:                    renderFooter,
  };
  const fn = render[page];
  if (fn) fn();
  else document.getElementById('admin-scroll').innerHTML = '<p style="padding:24px;color:var(--text-muted)">No editor for this page yet.</p>';
}

// ── Helpers ───────────────────────────────────────────────────────────────────
function section(title, bodyHTML, openByDefault = true) {
  return `
    <div class="cms-section">
      <div class="cms-section-header ${openByDefault ? 'open' : ''}" onclick="toggleSection(this)">
        <h3>${title}</h3>
        <i class="fa-solid fa-chevron-down chevron"></i>
      </div>
      <div class="cms-section-body ${openByDefault ? 'open' : ''}">${bodyHTML}</div>
    </div>`;
}

function toggleSection(header) {
  header.classList.toggle('open');
  header.nextElementSibling.classList.toggle('open');
}

function field(label, inputHTML, hint='') {
  return `<div class="field-group"><label>${label}${hint ? `<span class="hint">${hint}</span>` : ''}</label>${inputHTML}</div>`;
}

function textInput(path, value, placeholder='') {
  return `<input type="text" class="cms-input" data-path="${path}" value="${esc(value)}" placeholder="${esc(placeholder)}" oninput="setPath('${path}', this.value)" />`;
}

function textArea(path, value) {
  return `<textarea class="cms-textarea" data-path="${path}" oninput="setPath('${path}', this.value)">${escText(value)}</textarea>`;
}

function imgField(pathSrc, src, pathAlt='', alt='') {
  const pathPos = pathSrc + '_position';
  const pos  = getPath(pathPos) || '50% 50%';
  const posX = pos.split(' ')[0] || '50%';
  const posY = pos.split(' ')[1] || '50%';
  const preview = src
    ? `<img class="img-preview" src="${esc(src)}" alt="" onerror="this.style.opacity=0.2" />`
    : `<div class="img-preview-placeholder"><i class="fa-regular fa-image"></i></div>`;
  const altField = pathAlt ? `<div style="margin-top:8px">${textInput(pathAlt, alt, 'Alt text')}</div>` : '';
  const focalPicker = `
    <div class="fac-focal-outer" style="${src ? '' : 'display:none'}">
      <div class="fac-focal-wrap">
        <img class="fac-focal-img" src="${esc(src)}" style="object-position:${esc(pos)}" />
        <div class="fac-focal-dot" style="left:${posX};top:${posY}"></div>
      </div>
      <input type="hidden" class="cms-input" data-path="${pathPos}" value="${esc(pos)}" />
      <span class="fac-focal-label"><i class="fa-solid fa-crosshairs"></i> Drag to reposition</span>
    </div>`;
  return `<div class="img-field-wrap">
    <div style="flex:1">
      <div style="display:flex;gap:7px;align-items:center">
        <input type="text" class="cms-input" data-path="${pathSrc}" value="${esc(src)}" placeholder="Path or URL to image"
          oninput="setPath('${pathSrc}', this.value); updateImgPreview(this)" style="flex:1" />
        <button type="button" class="media-upload-btn" onclick="openMediaPicker(this.previousElementSibling,'images')">
          <i class="fa-solid fa-cloud-arrow-up"></i> Upload
        </button>
      </div>
      ${altField}
    </div>
    ${preview}
  </div>${focalPicker}`;
}

function updateImgPreview(input) {
  const wrap = input.closest('.img-field-wrap');
  if (!wrap) return;
  const preview = wrap.querySelector('.img-preview, .img-preview-placeholder');
  if (!preview) return;
  preview.outerHTML = input.value
    ? `<img class="img-preview" src="${esc(input.value)}" alt="" onerror="this.style.opacity=0.2" />`
    : `<div class="img-preview-placeholder"><i class="fa-regular fa-image"></i></div>`;
  /* Sync focal picker when photo path changes */
  const fg = wrap.closest('.field-group');
  const fo = fg && fg.querySelector('.fac-focal-outer');
  if (fo) {
    const fImg = fo.querySelector('.fac-focal-img');
    if (fImg) fImg.src = input.value || '';
    fo.style.display = input.value ? '' : 'none';
  }
}

function facPhotoField(idx, src, alt, pos) {
  return imgField(`faculty.${idx}.photo`, src, `faculty.${idx}.photo_alt`, alt);
}

/* Focal point drag — event delegation, works for all pickers */
(function () {
  let active = null;
  function applyFocal(e, wrap) {
    const r = wrap.getBoundingClientRect();
    const cx = e.touches ? e.touches[0].clientX : e.clientX;
    const cy = e.touches ? e.touches[0].clientY : e.clientY;
    const x = Math.max(0, Math.min(100, Math.round((cx - r.left) / r.width * 100)));
    const y = Math.max(0, Math.min(100, Math.round((cy - r.top) / r.height * 100)));
    const pos = x + '% ' + y + '%';
    const img = wrap.querySelector('.fac-focal-img');
    if (img) img.style.objectPosition = pos;
    const dot = wrap.querySelector('.fac-focal-dot');
    if (dot) { dot.style.left = x + '%'; dot.style.top = y + '%'; }
    const outer = wrap.closest('.fac-focal-outer');
    const inp = outer && outer.querySelector('input[type="hidden"]');
    if (inp) { inp.value = pos; setPath(inp.dataset.path, pos); }
  }
  document.addEventListener('mousedown', function (e) {
    const w = e.target.closest('.fac-focal-wrap');
    if (!w) return;
    active = w; applyFocal(e, w);
  });
  document.addEventListener('mousemove', function (e) {
    if (active) applyFocal(e, active);
  });
  document.addEventListener('mouseup', function () { active = null; });
  document.addEventListener('touchstart', function (e) {
    const w = e.target.closest('.fac-focal-wrap');
    if (w) { applyFocal(e, w); e.preventDefault(); }
  }, { passive: false });
  document.addEventListener('touchmove', function (e) {
    const w = e.target.closest('.fac-focal-wrap');
    if (w) { applyFocal(e, w); e.preventDefault(); }
  }, { passive: false });
})();

function pdfField(path, value) {
  return `<div class="pdf-field-wrap">
    <div class="field-type-ico pdf"><i class="fa-solid fa-file-pdf"></i></div>
    <input type="text" class="cms-input" data-path="${path}" value="${esc(value)}"
      placeholder="Path to PDF  e.g. assets/uploads/pdfs/file.pdf"
      oninput="setPath('${path}', this.value)" />
    <button type="button" class="media-upload-btn" onclick="openMediaPicker(this.previousElementSibling,'pdfs')">
      <i class="fa-solid fa-cloud-arrow-up"></i> Upload
    </button>
  </div>`;
}

function videoField(path, value) {
  return `<div class="video-field-wrap">
    <div class="field-type-ico video"><i class="fa-solid fa-film"></i></div>
    <input type="text" class="cms-input" data-path="${path}" value="${esc(value)}"
      placeholder="Path to video  e.g. assets/uploads/videos/file.mp4"
      oninput="setPath('${path}', this.value)" />
    <button type="button" class="media-upload-btn" onclick="openMediaPicker(this.previousElementSibling,'videos')">
      <i class="fa-solid fa-cloud-arrow-up"></i> Upload
    </button>
  </div>`;
}

function esc(v)     { return String(v ?? '').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
function escText(v) { return String(v ?? '').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

function setPath(path, value) {
  const parts = path.split('.');
  let obj = pageData;
  for (let i = 0; i < parts.length - 1; i++) {
    const key = isNaN(parts[i]) ? parts[i] : Number(parts[i]);
    if (obj[key] === undefined) obj[key] = isNaN(parts[i+1]) ? {} : [];
    obj = obj[key];
  }
  const last = parts[parts.length - 1];
  obj[isNaN(last) ? last : Number(last)] = value;
}

function getPath(path) {
  const parts = path.split('.');
  let obj = pageData;
  for (const p of parts) {
    if (obj == null) return '';
    obj = obj[isNaN(p) ? p : Number(p)];
  }
  return obj ?? '';
}

/* Re-render the current page WITHOUT losing the scroll position or
   which sections are open — so adding/removing rows doesn't throw
   the editor back to the top of a "fresh" page. */
function rerenderKeepScroll() {
  const scroll = document.getElementById('admin-scroll');
  const pos    = scroll ? scroll.scrollTop : 0;
  const open   = Array.from(document.querySelectorAll('#admin-scroll .cms-section-header'))
                      .map(h => h.classList.contains('open'));
  renderPage(currentPage);
  document.querySelectorAll('#admin-scroll .cms-section-header').forEach((h, i) => {
    if (open[i] !== undefined && open[i] !== h.classList.contains('open')) {
      h.classList.toggle('open');
      h.nextElementSibling.classList.toggle('open');
    }
  });
  if (scroll) scroll.scrollTop = pos;
}

function addItem(path, template) {
  const parts = path.split('.');
  let obj = pageData;
  for (let i = 0; i < parts.length - 1; i++) obj = obj[parts[i]];
  const key = parts[parts.length - 1];
  if (!Array.isArray(obj[key])) obj[key] = [];
  obj[key].push(JSON.parse(JSON.stringify(template)));
  const newIdx = obj[key].length - 1;
  rerenderKeepScroll();
  /* Glide to the new row and focus its first field so typing can continue */
  const input = document.querySelector(
    `#admin-scroll [data-path^="${path}.${newIdx}."], #admin-scroll [data-path="${path}.${newIdx}"]`
  );
  if (input) {
    const row = input.closest('.repeater-item') || input;
    row.scrollIntoView({ block: 'center', behavior: 'smooth' });
    try { input.focus({ preventScroll: true }); } catch (e) {}
  }
}

function removeItem(path, idx) {
  const parts = path.split('.');
  let obj = pageData;
  for (let i = 0; i < parts.length - 1; i++) obj = obj[parts[i]];
  const key = parts[parts.length - 1];
  obj[key].splice(idx, 1);
  rerenderKeepScroll();
}


// ── Save ──────────────────────────────────────────────────────────────────────
async function saveCurrentPage() {
  const btn = document.getElementById('save-btn');
  btn.classList.add('loading');
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving…';
  try {
    const res  = await fetch('cms-save.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
      body: JSON.stringify({ page: currentPage, version: pageVersions[currentPage] ?? 0, data: pageData }),
    });
    const json = await res.json();
    if (json.ok) {
      pageVersions[currentPage] = json.version;
      allData[currentPage] = JSON.parse(JSON.stringify(pageData));
      logChange(currentPage, pageTitles[currentPage] || currentPage);
      showSavePopup(pageTitles[currentPage] || currentPage);
    } else if (json.conflict) {
      showToast(json.error, 'error');
    } else {
      showToast('Error: ' + json.error, 'error');
    }
  } catch(err) {
    showToast('Network error: ' + err.message, 'error');
  } finally {
    btn.classList.remove('loading');
    btn.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> <span>Save Changes</span>';
  }
}

// ── Revision history ──────────────────────────────────────────────────────────
let historyPage = null;

function openHistory() {
  if (!currentPage || currentPage === 'dashboard') return;
  historyPage = currentPage;
  document.getElementById('history-title').textContent =
    'Revision History — ' + (pageTitles[historyPage] || historyPage);
  document.getElementById('history-overlay').classList.add('open');
  loadHistory();
}

function closeHistory() {
  document.getElementById('history-overlay').classList.remove('open');
}

async function revisionsApi(action, extra = {}) {
  const fd = new FormData();
  fd.append('action', action);
  fd.append('page', historyPage);
  fd.append('_csrf', CSRF_TOKEN);
  for (const [k, v] of Object.entries(extra)) fd.append(k, v);
  const res = await fetch('revisions.php', { method: 'POST', body: fd });
  return res.json();
}

async function loadHistory() {
  const body = document.getElementById('history-body');
  body.innerHTML = '<div class="hist-empty"><i class="fa-solid fa-spinner fa-spin"></i> Loading…</div>';
  try {
    const json = await revisionsApi('list');
    if (!json.ok) { body.innerHTML = '<div class="hist-empty">' + esc(json.error) + '</div>'; return; }
    if (!json.items.length) { body.innerHTML = '<div class="hist-empty">No history recorded yet.</div>'; return; }

    body.innerHTML = json.items.map(function (r) {
      const isCurrent = Number(r.version) === Number(json.current);
      return '<div class="hist-row' + (isCurrent ? ' current' : '') + '">' +
        '<div class="hist-v">v' + esc(r.version) +
          (isCurrent ? '<span class="hist-badge">current</span>' : '') + '</div>' +
        '<div class="hist-meta">' +
          '<strong>' + esc(r.saved_at) + '</strong>' +
          '<span>by ' + esc(r.saved_by || 'unknown') + ' · ' + Number(r.size).toLocaleString() + ' bytes</span>' +
          (r.note ? '<em>' + esc(r.note) + '</em>' : '') +
        '</div>' +
        '<div class="hist-actions">' +
          '<button onclick="viewRevision(' + Number(r.version) + ')"><i class="fa-solid fa-eye"></i> View</button>' +
          (isCurrent ? '' :
            '<button class="hist-restore" onclick="restoreRevision(' + Number(r.version) + ')">' +
            '<i class="fa-solid fa-rotate-left"></i> Restore</button>') +
        '</div>' +
      '</div>';
    }).join('');
  } catch (e) {
    body.innerHTML = '<div class="hist-empty">Network error</div>';
  }
}

async function viewRevision(version) {
  const body = document.getElementById('history-body');
  body.innerHTML = '<div class="hist-empty"><i class="fa-solid fa-spinner fa-spin"></i> Loading…</div>';
  try {
    const json = await revisionsApi('get', { version: version });
    if (!json.ok) { body.innerHTML = '<div class="hist-empty">' + esc(json.error) + '</div>'; return; }
    body.innerHTML =
      '<button class="hist-back" onclick="loadHistory()"><i class="fa-solid fa-arrow-left"></i> Back to history</button>' +
      '<pre class="hist-json">' + esc(JSON.stringify(json.data, null, 2)) + '</pre>';
  } catch (e) {
    body.innerHTML = '<div class="hist-empty">Network error</div>';
  }
}

async function restoreRevision(version) {
  if (!confirm('Restore version ' + version + '?\n\nThe current content becomes a new version, so nothing in the history is lost.')) return;
  try {
    const json = await revisionsApi('restore', { version: version });
    if (!json.ok) { showToast('Restore failed: ' + (json.error || 'unknown'), 'error'); return; }

    pageVersions[historyPage] = json.version;
    allData[historyPage]      = json.data;

    // If the restored page is the one on screen, reload the editor so the
    // fields show the restored values rather than the ones being replaced.
    if (currentPage === historyPage) {
      pageData = JSON.parse(JSON.stringify(json.data));
      renderPage(currentPage);
    }

    showToast('Restored version ' + json.restoredFrom + ' as v' + json.version, 'success');
    loadHistory();
  } catch (e) {
    showToast('Network error', 'error');
  }
}

function showToast(msg, type='success') {
  const t = document.getElementById('toast');
  t.className = 'show ' + type;
  t.innerHTML = `<i class="fa-solid ${type==='success'?'fa-check-circle':'fa-triangle-exclamation'}"></i> ${msg}`;
  clearTimeout(t._timer);
  t._timer = setTimeout(() => { t.className = ''; }, 3200);
}

// ── Save Popup ────────────────────────────────────────────────────────────────
let _spTimer = null;

function showSavePopup(pageName) {
  document.getElementById('sp-subtitle').innerHTML =
    `<strong>${pageName}</strong> has been saved<br>and is now live on the site.`;
  const popup = document.getElementById('save-popup');
  const bar   = document.getElementById('sp-bar');
  popup.classList.add('show');
  document.body.style.overflow = 'hidden';

  // Reset and animate the countdown bar (3 s)
  bar.style.transition = 'none';
  bar.style.transform  = 'scaleX(1)';
  requestAnimationFrame(() => {
    requestAnimationFrame(() => {
      bar.style.transition  = 'transform 3s linear';
      bar.style.transform   = 'scaleX(0)';
    });
  });

  clearTimeout(_spTimer);
  _spTimer = setTimeout(closeSavePopup, 3000);
}

function closeSavePopup() {
  clearTimeout(_spTimer);
  const popup = document.getElementById('save-popup');
  popup.classList.remove('show');
  document.body.style.overflow = '';
}

// ── Change History ────────────────────────────────────────────────────────────
function logChange(page, pageName) {
  const h = JSON.parse(localStorage.getItem('cms_history') || '[]');
  h.unshift({ page, pageName, time: new Date().toISOString() });
  if (h.length > 50) h.splice(50);
  localStorage.setItem('cms_history', JSON.stringify(h));
}

function getHistory() {
  return JSON.parse(localStorage.getItem('cms_history') || '[]');
}

function clearHistory() {
  if (!confirm('Clear all change history?')) return;
  localStorage.removeItem('cms_history');
  renderDashboard();
}

// ══════════════════════════════════════════════════════════════════════════════
// PAGE EDITORS
// ══════════════════════════════════════════════════════════════════════════════

function renderIndex() {
  const d = pageData;
  let html = '';
  html += section('Hero Section', `
    <div class="two-col">
      ${field('Badge Text', textInput('hero.badge', d.hero?.badge))}
      ${field('Main Title', textInput('hero.title', d.hero?.title))}
    </div>
    ${field('Subtitle', textArea('hero.subtitle', d.hero?.subtitle))}
        <p style="font-size:.75rem;font-weight:700;color:var(--text-muted);margin:14px 0 6px;text-transform:uppercase;letter-spacing:.6px">AACCUP Accreditation Button</p>
    <div class="info-box">When a PDF is uploaded here, the hero's "Scroll to Learn More" link becomes a gold button that opens this document in the flipbook viewer. Remove the path to bring the scroll link back.</div>
    ${field('AACCUP Accreditation PDF', pdfField('hero.aaccup_pdf', d.hero?.aaccup_pdf ?? ''))}
    ${field('Button Label', textInput('hero.aaccup_label', d.hero?.aaccup_label ?? '', 'View AACCUP Level 2 Accreditation 2022'))}

  `);
  let statsHTML = (d.stats || []).map((s, i) => `
    <div class="repeater-item">
      <div class="repeater-item-header"><span class="repeater-item-label">Stat ${i+1}</span></div>
      <div class="two-col">
        ${field('Target Number', textInput(`stats.${i}.target`, s.target))}
        ${field('Suffix (e.g. +)', textInput(`stats.${i}.suffix`, s.suffix))}
      </div>
      ${field('Label', textInput(`stats.${i}.label`, s.label))}
    </div>`).join('');
  html += section('Stats Strip', statsHTML, false);
  html += section('Director Message', `
    <div class="two-col">
      ${field('Director Name', textInput('director.name', d.director?.name))}
      ${field('Director Title', textInput('director.title', d.director?.title))}
    </div>
    ${field('Director Photo', imgField('director.image', d.director?.image, 'director.image_alt', d.director?.image_alt))}
    ${field('Director Video URL (YouTube)', textInput('director.video_url', d.director?.video_url ?? ''))}
    ${(d.director?.paragraphs || []).map((p, i) => field(`Paragraph ${i+1}`, textArea(`director.paragraphs.${i}`, p))).join('')}
  `, false);
  let progHTML = (d.programs || []).map((p, i) => `
    <div class="repeater-item">
      <div class="repeater-item-header"><span class="repeater-item-label">${p.id?.toUpperCase() || 'Program ' + (i+1)}</span></div>
      <div class="two-col">
        ${field('Number', textInput(`programs.${i}.number`, p.number))}
        ${field('Link', textInput(`programs.${i}.link`, p.link))}
      </div>
      ${field('Card Title (use \\n for line break)', textArea(`programs.${i}.title`, p.title))}
      ${field('Card Image', imgField(`programs.${i}.image`, p.image, `programs.${i}.image_alt`, p.image_alt))}
    </div>`).join('');
  html += section('Programs Under Survey', progHTML, false);
  let facHTML = (d.facilities || []).map((f, i) => `
    <div class="repeater-item">
      <div class="repeater-item-header"><span class="repeater-item-label">Facility ${i+1}</span></div>
      ${field('Label', textInput(`facilities.${i}.label`, f.label))}
      ${field('Image', imgField(`facilities.${i}.image`, f.image, `facilities.${i}.alt`, f.alt))}
    </div>`).join('');
  html += section('Campus Facilities', facHTML, false);
  let avpHTML = (d.avp || []).map((v, i) => `
    <div class="repeater-item">
      <div class="repeater-item-header"><span class="repeater-item-label">Video ${i+1}</span></div>
      ${field('YouTube Video ID', textInput(`avp.${i}.youtube_id`, v.youtube_id, 'e.g. dQw4w9WgXcQ'))}
      ${field('Title', textInput(`avp.${i}.title`, v.title))}
      ${field('Description', textArea(`avp.${i}.description`, v.description))}
    </div>`).join('');
  html += section('Audio Visual Presentations', avpHTML, false);
  document.getElementById('admin-scroll').innerHTML = html;
}

function renderAbout() {
  const d = pageData;
  let html = '';
  html += section('History Section', `
    <div class="two-col">
      ${field('Main Image', imgField('history.image_main', d.history?.image_main, 'history.image_main_alt', d.history?.image_main_alt))}
      ${field('Accent Image', imgField('history.image_accent', d.history?.image_accent, 'history.image_accent_alt', d.history?.image_accent_alt))}
    </div>
    ${field('Badge Years (e.g. 120+)', textInput('history.badge_years', d.history?.badge_years))}
        ${field('History Video URL (YouTube) <span class="hint">the "Watch PUP-Maragondon History" button appears only when this is filled</span>', textInput('history.video_url', d.history?.video_url ?? ''))}

    ${(d.history?.paragraphs || []).map((p, i) => field(`Paragraph ${i+1}`, textArea(`history.paragraphs.${i}`, p))).join('')}
  `);
  html += section('Vision, Mission & Values', `
    ${field('Vision', textArea('vmv.vision', d.vmv?.vision))}
    ${field('Mission', textArea('vmv.mission', d.vmv?.mission))}
    ${(d.vmv?.core_values_brief || []).map((v, i) => field(`Core Value ${i+1}`, textInput(`vmv.core_values_brief.${i}`, v))).join('')}
  `, false);
  let tlHTML = (d.timeline || []).map((t, i) => `
    <div class="repeater-item">
      <div class="repeater-item-header">
        <span class="repeater-item-label">${t.year || 'Entry ' + (i+1)}</span>
        <button class="btn-icon" onclick="removeItem('timeline', ${i})"><i class="fa-solid fa-trash"></i></button>
      </div>
      <div class="two-col">
        ${field('Year', textInput(`timeline.${i}.year`, t.year ?? ''))}
        ${field('Short Event', textInput(`timeline.${i}.event`, t.event ?? ''))}
      </div>
      ${field('Full Detail', textArea(`timeline.${i}.detail`, t.detail ?? ''))}
      ${field('Photo', imgField(`timeline.${i}.image`, t.image ?? '', `timeline.${i}.image_alt`, t.image_alt ?? ''))}
    </div>`).join('');
  tlHTML += `<button class="add-row-btn" onclick="addItem('timeline', {year:'',event:'',detail:'',image:'',image_alt:''})"><i class="fa-solid fa-plus"></i> Add Timeline Entry</button>`;
  html += section('Campus Timeline', tlHTML, false);
  let leadHTML = (d.leadership || []).map((l, i) => `
    <div class="repeater-item">
      <div class="repeater-item-header">
        <span class="repeater-item-label">Leader ${i+1}${l.title ? ' — ' + l.title : ''}</span>
        <button class="btn-icon" onclick="removeItem('leadership', ${i})"><i class="fa-solid fa-trash"></i></button>
      </div>
      <div class="two-col">
        ${field('Name', textInput(`leadership.${i}.name`, l.name))}
        ${field('Title / Position', textInput(`leadership.${i}.title`, l.title))}
      </div>
      ${field('Photo', imgField(`leadership.${i}.image`, l.image, `leadership.${i}.image_alt`, l.image_alt))}
    </div>`).join('');
  leadHTML += `<button class="add-row-btn" onclick="addItem('leadership', {name:'',title:'',image:'',image_alt:''})"><i class="fa-solid fa-plus"></i> Add Leader</button>`;
  leadHTML += `<div style="margin-top:16px;padding-top:16px;border-top:1px solid rgba(0,0,0,0.07)">${field('Organizational Chart URL', textInput('org_chart_url', d.org_chart_url, 'https://... (leave blank to disable button)'))}</div>`;
  html += section('Campus Leadership', leadHTML, false);
  let affHTML = (d.affiliations || []).map((a, i) => `
    <div class="repeater-item">
      <div class="repeater-item-header">
        <span class="repeater-item-label">${a.name || 'Affiliation ' + (i+1)}</span>
        <button class="btn-icon" onclick="removeItem('affiliations', ${i})"><i class="fa-solid fa-trash"></i></button>
      </div>
      <div class="two-col">
        ${field('Name', textInput(`affiliations.${i}.name`, a.name))}
        ${field('Logo', imgField(`affiliations.${i}.image`, a.image, `affiliations.${i}.image_alt`, a.image_alt))}
      </div>
    </div>`).join('');
  affHTML += `<button class="add-row-btn" onclick="addItem('affiliations', {name:'',image:'',image_alt:''})"><i class="fa-solid fa-plus"></i> Add Affiliation</button>`;
  html += section('Affiliations', affHTML, false);
  document.getElementById('admin-scroll').innerHTML = html;
}

function renderGoodGovernance() {
  const d = pageData;
  let html = '';
  html += section('Page Hero', `
    <div class="two-col">
      ${field('Eyebrow Text', textInput('hero.eyebrow', d.hero?.eyebrow ?? ''))}
      ${field('Page Title', textInput('hero.title', d.hero?.title ?? ''))}
    </div>
    ${field('Hero Subtitle', textArea('hero.subtitle', d.hero?.subtitle ?? ''))}
  `);
  html += section('Introduction Block', `
    <div class="two-col">
      ${field('Section Heading', textInput('intro.heading', d.intro?.heading ?? ''))}
      ${field('Fiscal Year', textInput('intro.year', d.intro?.year ?? '2025'))}
    </div>
    ${field('Description', textArea('intro.description', d.intro?.description ?? ''))}
  `);
  const cats = d.categories || [];
  let catsHTML = cats.map((cat, ci) => {
    const docs = cat.documents || [];
    let docsHTML = docs.map((doc, di) => {
      const yrSel = ['2023','2024','2025','2026'].map(y =>
        `<option value="${y}" ${(doc.year ?? '2026') === y ? 'selected' : ''}>${y}</option>`
      ).join('');
      return `
      <div class="repeater-item" style="margin-top:8px">
        <div class="repeater-item-header">
          <span class="repeater-item-label">Link ${di + 1}</span>
          <button type="button" class="btn-icon" onclick="removeItem('categories.${ci}.documents', ${di}, renderGoodGovernance)">
            <i class="fa-solid fa-trash"></i>
          </button>
        </div>
        <div class="two-col">
          ${field('Link Title', textInput(`categories.${ci}.documents.${di}.title`, doc.title ?? ''))}
          ${field('Year', `<select class="cms-input" style="height:38px;padding:0 10px" onchange="setPath('categories.${ci}.documents.${di}.year',this.value)">${yrSel}</select>`)}
        </div>
        ${field('URL <span class="hint">paste the full link (https://…)</span>', `<input type="url" class="cms-input" data-path="categories.${ci}.documents.${di}.url" placeholder="https://example.com/document" value="${(doc.url ?? '').replace(/"/g,'&quot;')}" oninput="setPath('categories.${ci}.documents.${di}.url',this.value)">`)}
      </div>`;
    }).join('');
    docsHTML += `<button type="button" class="add-row-btn" style="margin-top:10px"
      onclick="addItem('categories.${ci}.documents', {title:'New Link',url:'',year:'2026'}, renderGoodGovernance)">
      <i class="fa-solid fa-plus"></i> Add Link
    </button>
    <button type="button" class="gg-batch-open-btn" onclick="ggToggleBatch(this)">
      <i class="fa-solid fa-table-cells"></i> Paste from Spreadsheet
    </button>
    <div class="gg-batch-panel">
      <div class="gg-batch-label"><i class="fa-solid fa-table-cells"></i> Paste from Excel / Google Sheets</div>
      <textarea class="gg-batch-textarea" placeholder="Copy cells from Excel or Google Sheets and paste here…&#10;&#10;Title (col A)&#9;URL (col B)&#9;Year (col C, optional)&#10;Annual Report 2026&#9;https://drive.google.com/…&#9;2026&#10;Budget Utilization&#9;https://drive.google.com/…"></textarea>
      <p class="gg-batch-hint">
        Select your rows in Excel / Google Sheets → <strong>Copy</strong> → click inside the box above → <strong>Paste</strong>.<br>
        Columns: <code>Title</code> <code>URL</code> <code>Year (optional)</code> — Year defaults to <code>2026</code> if omitted.<br>
        Header rows are skipped automatically. Links are <strong>appended</strong> to existing ones.
      </p>
      <div class="gg-batch-actions">
        <button type="button" class="gg-import-btn" onclick="ggImportBatch(this, ${ci})">
          <i class="fa-solid fa-file-import"></i> Import Links
        </button>
        <button type="button" class="gg-cancel-btn" onclick="ggToggleBatch(this.closest('.gg-batch-panel').previousElementSibling)">
          Cancel
        </button>
      </div>
    </div>`;
    return `
    <div class="repeater-item">
      <div class="repeater-item-header">
        <span class="repeater-item-label">${cat.title || 'Category ' + (ci+1)}</span>
        <button type="button" class="btn-icon" onclick="removeItem('categories', ${ci}, renderGoodGovernance)">
          <i class="fa-solid fa-trash"></i>
        </button>
      </div>
      <div class="two-col">
        ${field('Category ID <span class="hint">anchor</span>', textInput(`categories.${ci}.id`, cat.id ?? ''))}
        ${field('Icon <span class="hint">FA class e.g. fa-coins</span>', textInput(`categories.${ci}.icon`, cat.icon ?? ''))}
      </div>
      ${field('Title', textInput(`categories.${ci}.title`, cat.title ?? ''))}
      ${field('Description', textArea(`categories.${ci}.description`, cat.description ?? ''))}
      <div class="field-group"><label>Documents</label>${docsHTML}</div>
    </div>`;
  }).join('');
  catsHTML += `<button type="button" class="add-row-btn"
    onclick="addItem('categories',{id:'new-cat',icon:'fa-file',title:'New Category',description:'',documents:[]}, renderGoodGovernance)">
    <i class="fa-solid fa-plus"></i> Add Category
  </button>`;
  html += section('Document Categories', catsHTML, false);
  document.getElementById('admin-scroll').innerHTML = html;
}

// ── Good Governance — batch spreadsheet import ────────────────────────────────
function ggToggleBatch(btn) {
  const panel = btn.nextElementSibling;
  const isOpen = panel.classList.contains('open');
  panel.classList.toggle('open', !isOpen);
  if (!isOpen) panel.querySelector('textarea').focus();
}

function ggImportBatch(importBtn, ci) {
  const panel    = importBtn.closest('.gg-batch-panel');
  const raw      = panel.querySelector('textarea').value.trim();
  if (!raw) { showToast('Nothing to import — paste your spreadsheet rows first.', 'error'); return; }

  const lines    = raw.split('\n').map(l => l.trimEnd()).filter(l => l.trim());
  const imported = [];

  for (const line of lines) {
    const cols = line.split('\t');
    const col0 = (cols[0] || '').trim();
    const col1 = (cols[1] || '').trim();
    const col2 = (cols[2] || '').trim();

    // Skip header-like rows (no URL found anywhere in the line)
    if (!line.includes('http')) continue;

    let title, url, year;

    if (cols.length === 1) {
      // Only a URL pasted
      url   = col0;
      title = ggTitleFromUrl(url);
      year  = '2026';
    } else if (cols.length === 2) {
      // Title + URL
      title = col0;
      url   = col1;
      year  = '2026';
    } else {
      // Title + URL + Year (or more columns — take first 3)
      title = col0;
      url   = col1;
      year  = /^\d{4}$/.test(col2) ? col2 : '2026';
    }

    if (!url.startsWith('http')) continue; // skip malformed rows
    imported.push({ title: title || ggTitleFromUrl(url), url, year });
  }

  if (!imported.length) {
    showToast('No valid rows found — make sure URLs start with https://', 'error');
    return;
  }

  // Append to existing documents
  if (!pageData.categories[ci].documents) pageData.categories[ci].documents = [];
  pageData.categories[ci].documents.push(...imported);

  showToast(`Imported ${imported.length} link${imported.length !== 1 ? 's' : ''} into "${pageData.categories[ci].title || 'Category ' + (ci+1)}"`, 'success');
    rerenderKeepScroll();
}

function ggTitleFromUrl(url) {
  try {
    const part = url.split('/').pop().split('?')[0];
    return decodeURIComponent(part)
      .replace(/\.[a-z]{2,4}$/i, '')
      .replace(/[-_]/g, ' ')
      .replace(/\b\w/g, c => c.toUpperCase())
      || 'Document';
  } catch { return 'Document'; }
}

function renderAccredTaskforce() {
  const d = pageData;
  let html = '';
  html += section('Page Hero', `
    <div class="two-col">
      ${field('Eyebrow Text', textInput('hero.eyebrow', d.hero?.eyebrow ?? ''))}
      ${field('Page Title', textInput('hero.title', d.hero?.title ?? ''))}
    </div>
    ${field('Hero Subtitle', textArea('hero.subtitle', d.hero?.subtitle ?? ''))}
  `);
  html += section('Survey Information', `
    <div class="two-col">
      ${field('Accrediting Body', textInput('survey.body', d.survey?.body ?? 'AACCUP'))}
      ${field('Survey Level', textInput('survey.level', d.survey?.level ?? 'Level II'))}
    </div>
    <div class="two-col">
      ${field('Survey Year', textInput('survey.year', d.survey?.year ?? '2026'))}
    </div>
    ${field('About the Accreditation', textArea('survey.description', d.survey?.description ?? ''))}
  `);
  const committees = d.committees || [];
  let commsHTML = committees.map((com, ci) => {
    const members = com.members || [];
    let membersHTML = members.map((m, mi) => `
      <div class="repeater-item" style="margin-top:8px">
        <div class="repeater-item-header">
          <span class="repeater-item-label">Member ${mi + 1}</span>
          <button type="button" class="btn-icon"
            onclick="removeItem('committees.${ci}.members', ${mi}, renderAccredTaskforce)">
            <i class="fa-solid fa-trash"></i>
          </button>
        </div>
        <div class="two-col">
          ${field('Full Name', textInput(`committees.${ci}.members.${mi}.name`, m.name ?? ''))}
          ${field('Position / Role', textInput(`committees.${ci}.members.${mi}.position`, m.position ?? ''))}
        </div>
        ${field('Department / Office', textInput(`committees.${ci}.members.${mi}.dept`, m.dept ?? ''))}
        ${field('Photo', imgField(`committees.${ci}.members.${mi}.image`, m.image ?? '', `committees.${ci}.members.${mi}.image_alt`, m.image_alt ?? ''))}
      </div>`).join('');
    membersHTML += `<button type="button" class="add-row-btn" style="margin-top:10px"
      onclick="addItem('committees.${ci}.members', {name:'',position:'Member',dept:'',image:'',image_alt:''}, renderAccredTaskforce)">
      <i class="fa-solid fa-plus"></i> Add Member
    </button>`;
    return `
    <div class="repeater-item">
      <div class="repeater-item-header">
        <span class="repeater-item-label">${com.title || 'Committee ' + (ci+1)}</span>
        <button type="button" class="btn-icon" onclick="removeItem('committees', ${ci}, renderAccredTaskforce)">
          <i class="fa-solid fa-trash"></i>
        </button>
      </div>
      <div class="two-col">
        ${field('Committee ID', textInput(`committees.${ci}.id`, com.id ?? ''))}
        ${field('Icon <span class="hint">FA class e.g. fa-star</span>', textInput(`committees.${ci}.icon`, com.icon ?? 'fa-users'))}
      </div>
      ${field('Committee Title', textInput(`committees.${ci}.title`, com.title ?? ''))}
      ${field('Description', textArea(`committees.${ci}.description`, com.description ?? ''))}
      <div class="field-group"><label>Members</label>${membersHTML}</div>
    </div>`;
  }).join('');
  commsHTML += `<button type="button" class="add-row-btn"
    onclick="addItem('committees',{id:'new',icon:'fa-users',title:'New Committee',description:'',members:[]}, renderAccredTaskforce)">
    <i class="fa-solid fa-plus"></i> Add Committee
  </button>`;
  html += section('Taskforce Committees', commsHTML, false);
  document.getElementById('admin-scroll').innerHTML = html;
}

function renderPdfsRepeater(pdfs, basePath, pdfIcon) {
  var html = '';
  (pdfs || []).forEach(function(p, j) {
    if (p.children !== undefined) {
      html += '<div class="repeater-item" style="background:var(--bg3);margin-bottom:6px;border-left:3px solid rgba(184,134,11,0.5)">';
      html += '<div class="repeater-item-header">';
      html += '<span class="repeater-item-label"><i class="fa-solid fa-folder-open" style="color:var(--gold);margin-right:4px"></i>Group ' + (j+1) + '</span>';
      html += '<button class="btn-icon" onclick="removeItem(\'' + basePath + '\',' + j + ')"><i class="fa-solid fa-trash"></i></button>';
      html += '</div>';
      html += field('Group Label', textInput(basePath + '.' + j + '.label', p.label || '', 'e.g. Annexes'));
      html += '<p style="font-size:.7rem;color:var(--text-muted);margin:8px 0 4px;font-weight:700;text-transform:uppercase;letter-spacing:.5px">Sub-tabs inside this group</p>';
      (p.children || []).forEach(function(ch, k) {
        html += '<div class="repeater-item" style="background:var(--bg2);margin-bottom:4px">';
        html += '<div class="repeater-item-header">';
        html += '<span class="repeater-item-label">Sub-tab ' + (k+1) + '</span>';
        html += '<button class="btn-icon" onclick="removeItem(\'' + basePath + '.' + j + '.children\',' + k + ')"><i class="fa-solid fa-trash"></i></button>';
        html += '</div>';
        html += '<div class="two-col">';
        html += field('Label', textInput(basePath + '.' + j + '.children.' + k + '.label', ch.label || '', 'e.g. Part A'));
        html += field('PDF File', pdfField(basePath + '.' + j + '.children.' + k + '.file', ch.file || ''));
        html += '</div></div>';
      });
      html += '<button class="add-row-btn" style="font-size:.74rem;margin-top:4px" onclick="addItem(\'' + basePath + '.' + j + '.children\',{label:\'\',file:\'\'})"><i class="fa-solid fa-plus"></i> Add Sub-tab</button>';
      html += '</div>';
    } else {
      var icon = pdfIcon ? '<i class="fa-solid fa-file-pdf" style="margin-right:5px;color:var(--red)"></i>' : '';
      html += '<div class="repeater-item" style="background:var(--bg3);margin-bottom:6px">';
      html += '<div class="repeater-item-header">';
      html += '<span class="repeater-item-label">' + icon + 'Extra Tab ' + (j+1) + '</span>';
      html += '<button class="btn-icon" onclick="removeItem(\'' + basePath + '\',' + j + ')"><i class="fa-solid fa-trash"></i></button>';
      html += '</div>';
      html += '<div class="two-col">';
      html += field('Tab Label', textInput(basePath + '.' + j + '.label', p.label || '', 'e.g. Annex A'));
      html += field('PDF File', pdfField(basePath + '.' + j + '.file', p.file || ''));
      html += '</div></div>';
    }
  });
  html += '<button class="add-row-btn" onclick="addItem(\'' + basePath + '\',{label:\'\',file:\'\'})"><i class="fa-solid fa-plus"></i> Add Extra Tab</button>';
  html += '<button class="add-row-btn" style="margin-top:6px;background:rgba(184,134,11,0.06);border-color:rgba(184,134,11,0.3);color:#b45309" onclick="addItem(\'' + basePath + '\',{label:\'Group\',children:[{label:\'\',file:\'\'}]})"><i class="fa-solid fa-folder-plus"></i> Add Tab Group</button>';
  return html;
}

function renderExhibit() {
  const d = pageData;
  let html = '';
  html += section('Certificate of Authenticity Spotlight', `
    <div class="two-col">
      ${field('Registration No.', textInput('npc_spotlight.registration_no', d.npc_spotlight?.registration_no))}
      ${field('Valid Until', textInput('npc_spotlight.valid_until', d.npc_spotlight?.valid_until))}
    </div>
    ${field('Description', textArea('npc_spotlight.description', d.npc_spotlight?.description))}
    ${field('Certificate Image', imgField('npc_spotlight.certificate_image', d.npc_spotlight?.certificate_image))}
    ${field('Certificate PDF', pdfField('npc_spotlight.certificate_pdf', d.npc_spotlight?.certificate_pdf ?? ''))}
  `);
  let statsHTML = (d.stats || []).map((s, i) => `
    <div class="repeater-item">
      <div class="repeater-item-header"><span class="repeater-item-label">Stat ${i+1}</span></div>
      <div class="two-col">
        ${field('Target Number', textInput(`stats.${i}.target`, s.target))}
        ${field('Label', textInput(`stats.${i}.label`, s.label))}
      </div>
    </div>`).join('');
  html += section('Stats Strip', statsHTML, false);
  let cardsHTML = (d.cards || []).map((c, i) => `
    <div class="repeater-item">
      <div class="repeater-item-header">
        <span class="repeater-item-label">${c.badge || i+1}. ${c.title || 'Card'}</span>
        <button class="btn-icon" onclick="removeItem('cards', ${i})"><i class="fa-solid fa-trash"></i></button>
      </div>
      <div class="two-col">
        ${field('Badge (number)', textInput(`cards.${i}.badge`, c.badge))}
        ${field('Title', textInput(`cards.${i}.title`, c.title))}
      </div>
      ${field('Description', textArea(`cards.${i}.description`, c.description))}
      <p style="font-size:.75rem;font-weight:700;color:var(--text-muted);margin:10px 0 6px;text-transform:uppercase;letter-spacing:.6px">Primary Document</p>
      <div class="two-col">
        ${field('PDF File', pdfField(`cards.${i}.pdf`, c.pdf ?? ''))}
        ${field('Tab Label', textInput(`cards.${i}.pdf_label`, c.pdf_label ?? '', 'e.g. Main Document'))}
      </div>
      <p style="font-size:.75rem;font-weight:700;color:var(--text-muted);margin:10px 0 6px;text-transform:uppercase;letter-spacing:.6px">Additional Documents <span style="font-weight:400;text-transform:none">(extra tabs alongside the primary)</span></p>
      ${renderPdfsRepeater(c.pdfs, 'cards.' + i + '.pdfs', false)}
    </div>`).join('');
  cardsHTML += `<button class="add-row-btn" onclick="addItem('cards', {id:'new-card',badge:'',title:'',description:'',pdf:'',pdf_label:'',pdfs:[]})"><i class="fa-solid fa-plus"></i> Add Exhibit Card</button>`;
  html += section('Exhibit Cards', cardsHTML);
  document.getElementById('admin-scroll').innerHTML = html;
}

function renderCertificate() {
  const d = pageData;
  let html = '';
  let filesHTML = (d.files || []).map((f, i) => `
    <div class="repeater-item">
      <div class="repeater-item-header">
        <span class="repeater-item-label"><i class="fa-solid fa-file-pdf" style="color:var(--red);margin-right:5px"></i>${f.label || 'Certificate ' + (i+1)}</span>
        <button class="btn-icon" onclick="removeItem('files', ${i})"><i class="fa-solid fa-trash"></i></button>
      </div>
      <div class="two-col">
        ${field('Label', textInput(`files.${i}.label`, f.label ?? '', 'e.g. Certificate of Authenticity 2026'))}
        ${field('PDF File', pdfField(`files.${i}.file`, f.file ?? ''))}
      </div>
    </div>`).join('');
  filesHTML += `<button class="add-row-btn" onclick="addItem('files', {label:'', file:''})"><i class="fa-solid fa-plus"></i> Add Certificate File</button>`;
  html += section('Certificate Files', `
    <div class="info-box">Upload one or more certificate <strong>PDF files</strong>. The website automatically shows the <strong>first page of each PDF</strong> as its preview — no separate photo upload needed. If you add several files, the page shows them as a slideshow and the viewer gets a tab for each.</div>
    ${filesHTML}
  `);
  html += section('Description (optional)', `
    ${field('Description — leave blank to hide it on the page', textArea('description', d.description ?? ''))}
  `, false);
  document.getElementById('admin-scroll').innerHTML = html;
}

function renderFooter() {
  const d = pageData;
  let html = '';
  html += section('Brand & Description', `
    ${field('Footer Description', textArea('description', d.description ?? ''))}
  `);
  html += section('Social Media Links', `
    <p style="font-size:.75rem;color:var(--text-muted);margin-bottom:12px">Leave as <strong>#</strong> to hide the icon, or paste the full URL.</p>
    <div class="two-col">
      ${field('<i class="fa-brands fa-facebook-f"></i> Facebook URL', textInput('social.facebook', d.social?.facebook ?? '#'))}
      ${field('<i class="fa-brands fa-twitter"></i> Twitter URL',    textInput('social.twitter',  d.social?.twitter  ?? '#'))}
    </div>
    <div class="two-col">
      ${field('<i class="fa-brands fa-youtube"></i> YouTube URL',   textInput('social.youtube',  d.social?.youtube  ?? '#'))}
      ${field('<i class="fa-brands fa-linkedin-in"></i> LinkedIn URL', textInput('social.linkedin', d.social?.linkedin ?? '#'))}
    </div>
  `, false);
  html += section('Contact Information', `
    <div class="two-col">
      ${field('Address Line 1', textInput('contact.address_line1', d.contact?.address_line1 ?? ''))}
      ${field('Address Line 2', textInput('contact.address_line2', d.contact?.address_line2 ?? ''))}
    </div>
    <div class="two-col">
      ${field('Phone Number', textInput('contact.phone', d.contact?.phone ?? ''))}
      ${field('Email Address', textInput('contact.email', d.contact?.email ?? ''))}
    </div>
  `, false);
  html += section('Copyright', `
    ${field('Copyright Text <span class="hint">(after the © symbol)</span>', textInput('copyright', d.copyright ?? ''))}
  `, false);
  document.getElementById('admin-scroll').innerHTML = html;
}

function renderBsmeProgram() {
  const d = pageData;
  let html = '';
  html += section('Hero Section', `
    <div class="two-col">
      ${field('Eyebrow Text', textInput('hero.eyebrow', d.hero?.eyebrow))}
      ${field('Subtitle', textInput('hero.subtitle', d.hero?.subtitle))}
    </div>
    <div class="two-col">
      ${field('Title Line 1', textInput('hero.title_line1', d.hero?.title_line1))}
      ${field('Title Accent Word', textInput('hero.title_accent', d.hero?.title_accent))}
    </div>
    ${field('Title Line 2', textInput('hero.title_line2', d.hero?.title_line2))}
    ${field('Description', textArea('hero.description', d.hero?.description))}
    <p style="font-size:.75rem;color:var(--text-muted);margin-bottom:8px">Hero Stats</p>
    <div class="two-col">
      ${(d.hero?.stats || []).map((s, i) => `
        <div class="repeater-item" style="margin-bottom:0">
          ${field(`Stat ${i+1} — Number`, textInput(`hero.stats.${i}.target`, s.target))}
          ${field(`Stat ${i+1} — Label`, textInput(`hero.stats.${i}.label`, s.label))}
        </div>`).join('')}
    </div>
  `);
  html += section('Program Description', `
    ${(d.description?.paragraphs || []).map((p, i) => field(`Paragraph ${i+1}`, textArea(`description.paragraphs.${i}`, p))).join('')}
    <p style="font-size:.75rem;color:var(--text-muted);margin:12px 0 8px">Program Details List</p>
    ${(d.description?.details || []).map((det, i) => `
      <div class="two-col" style="margin-bottom:8px">
        ${field('Label', textInput(`description.details.${i}.label`, det.label))}
        ${field('Value', textInput(`description.details.${i}.value`, det.value))}
      </div>`).join('')}
  `, false);
  html += section('Program Chair Message', `
    ${field('Chair Photo', imgField('chair.image', d.chair?.image, 'chair.image_alt', d.chair?.image_alt))}
    ${field('Chair Video URL (YouTube)', textInput('chair.video_url', d.chair?.video_url ?? ''))}
    <div class="two-col">
      ${field('Chair Name', textInput('chair.name', d.chair?.name ?? ''))}
      ${field('Chair Title / Rank', textInput('chair.title', d.chair?.title ?? 'PROGRAM CHAIR'))}
    </div>
    ${field('Image Position (CSS)', textInput('chair.image_position', d.chair?.image_position ?? '50% 20%', 'e.g. 50% 20%'))}
    ${(d.chair?.paragraphs || []).map((p, i) => field(`Paragraph ${i+1}`, textArea(`chair.paragraphs.${i}`, p))).join('')}
  `, false);
  html += section('Program Objectives & Outcomes', `
    ${field('Section Intro', textArea('objectives.intro', d.objectives?.intro))}
    <p style="font-size:.75rem;color:var(--text-muted);margin:10px 0 8px;font-weight:700">Program Educational Objectives (PEOs)</p>
    ${(d.objectives?.peos || []).map((p, i) => `
      <div class="two-col" style="margin-bottom:8px">
        ${field('Code', textInput(`objectives.peos.${i}.code`, p.code))}
        ${field('Text', textArea(`objectives.peos.${i}.text`, p.text))}
      </div>`).join('')}
    <p style="font-size:.75rem;color:var(--text-muted);margin:14px 0 8px;font-weight:700">Student Outcomes (SOs)</p>
    ${(d.objectives?.sos || []).map((s, i) => `
      <div class="two-col" style="margin-bottom:8px">
        ${field('Code', textInput(`objectives.sos.${i}.code`, s.code))}
        ${field('Text', textArea(`objectives.sos.${i}.text`, s.text))}
      </div>`).join('')}
  `, false);
  html += section('Audio-Visual Presentation (AVP)', `
    ${field('YouTube Video ID', textInput('avp.youtube_id', d.avp?.youtube_id, 'e.g. dQw4w9WgXcQ'))}
    ${field('Video Caption', textInput('avp.caption', d.avp?.caption))}
  `, false);
  html += section('Narratives', `
    <p style="font-size:.75rem;color:var(--text-muted);margin-bottom:14px">Four narrative videos documenting key accreditation areas. Leave YouTube ID blank to show a placeholder.</p>
    ${[
      ['extension',          'Extension',          'fa-hands-helping'],
      ['faculty_development','Faculty Development', 'fa-chalkboard-user'],
      ['instruction',        'Instruction',        'fa-book-open'],
      ['library',            'Library',            'fa-book'],
    ].map(([key, label, icon]) => `
      <div class="repeater-item" style="margin-bottom:10px">
        <div class="repeater-item-header"><span class="repeater-item-label"><i class="fa-solid ${icon}" style="margin-right:6px;color:var(--gold-dark)"></i>${label}</span></div>
        <div class="two-col">
          ${field('YouTube Video ID or URL', textInput(`narratives.${key}.youtube_id`, d.narratives?.[key]?.youtube_id, 'e.g. jNQXAC9IVRw or full URL'))}
          ${field('Video Thumbnail', imgField(`narratives.${key}.thumbnail`, d.narratives?.[key]?.thumbnail ?? ''))}
          ${field('Caption', textInput(`narratives.${key}.caption`, d.narratives?.[key]?.caption))}
          ${field('Document PDF', pdfField(`narratives.${key}.pdf`, d.narratives?.[key]?.pdf ?? ''))}
          ${field('Document PDF Label', textInput(`narratives.${key}.pdf_label`, d.narratives?.[key]?.pdf_label))}
        </div>
                <p style="font-size:.72rem;font-weight:700;color:var(--text-muted);margin:10px 0 6px;text-transform:uppercase;letter-spacing:.6px">Additional Documents <span style="font-weight:400;text-transform:none">(extra files / folders shown as tabs in the viewer)</span></p>
        ${renderPdfsRepeater(d.narratives?.[key]?.pdfs, `narratives.${key}.pdfs`, false)}
      </div>`).join('')}
  `, false);
  let galleryHTML = (d.gallery || []).map((g, i) => `
    <div class="repeater-item">
      <div class="repeater-item-header">
        <span class="repeater-item-label">Photo ${i+1}</span>
        <button class="btn-icon" onclick="removeItem('gallery', ${i})"><i class="fa-solid fa-trash"></i></button>
      </div>
      ${field('Image', imgField(`gallery.${i}.image`, g.image, `gallery.${i}.alt`, g.alt))}
      ${field('Caption Label', textInput(`gallery.${i}.label`, g.label))}
    </div>`).join('');
  galleryHTML += `<button class="add-row-btn" onclick="addItem('gallery', {image:'',alt:'',label:''})"><i class="fa-solid fa-plus"></i> Add Gallery Photo</button>`;
  html += section('Program Gallery', galleryHTML, false);
  let alumniHTML = (d.alumni || []).map((a, i) => `
    <div class="repeater-item">
      <div class="repeater-item-header">
        <span class="repeater-item-label">${a.name || 'Alumni ' + (i+1)}</span>
        <button class="btn-icon" onclick="removeItem('alumni', ${i})"><i class="fa-solid fa-trash"></i></button>
      </div>
      <div class="two-col">
        ${field('Name', textInput(`alumni.${i}.name`, a.name))}
        ${field('Role / Company', textInput(`alumni.${i}.role`, a.role))}
      </div>
      <div class="two-col">
        ${field('Batch Year', textInput(`alumni.${i}.batch`, a.batch))}
        ${field('Video YouTube ID/URL', textInput(`alumni.${i}.video_url`, a.video_url))}
      </div>
      <div class="two-col">
        ${field('Video Title (modal heading)', textInput(`alumni.${i}.video_title`, a.video_title ?? ''))}
      </div>
      ${field('Photo', imgField(`alumni.${i}.photo`, a.photo, `alumni.${i}.photo_alt`, a.photo_alt))}
      ${field('Quote', textArea(`alumni.${i}.quote`, a.quote))}
    </div>`).join('');
  alumniHTML += `<button class="add-row-btn" onclick="addItem('alumni', {name:'',role:'',batch:'',quote:'',photo:'',photo_alt:'',video_url:'',video_title:''})"><i class="fa-solid fa-plus"></i> Add Alumni</button>`;
  html += section('Alumni Messages', alumniHTML, false);
  let facultyHTML = (d.faculty || []).map((f, i) => `
    <div class="repeater-item">
      <div class="repeater-item-header">
        <span class="repeater-item-label">${f.name || 'Faculty ' + (i+1)}</span>
        <button class="btn-icon" onclick="removeItem('faculty', ${i})"><i class="fa-solid fa-trash"></i></button>
      </div>
      <div class="two-col">
        ${field('Name', textInput(`faculty.${i}.name`, f.name))}
        ${field('Title / Rank', textInput(`faculty.${i}.title`, f.title))}
      </div>
      ${field('Photo', facPhotoField(i, f.photo, f.photo_alt, f.photo_position))}
      ${field('Specializations', `<input type="text" class="cms-input" value="${esc((f.specializations||[]).join(', '))}" placeholder="e.g. Machine Design, Thermodynamics" oninput="setPath('faculty.${i}.specializations', this.value.split(',').map(s=>s.trim()))" />`)}
      <small style="color:var(--text-muted);font-size:.7rem">Separate specializations with commas</small>
    </div>`).join('');
  facultyHTML += `<button class="add-row-btn" onclick="addItem('faculty', {name:'',title:'',specializations:[],photo:'',photo_alt:'',photo_position:'50% 20%'})"><i class="fa-solid fa-plus"></i> Add Faculty Member</button>`;
  html += section('Faculty Members', facultyHTML, false);
  document.getElementById('admin-scroll').innerHTML = html;
}

function renderBsmeCompliance() {
  const d = pageData;
  let html = '';
  html += section('Hero / Page Header', `
    ${field('Eyebrow Text', textInput('hero.eyebrow', d.hero?.eyebrow))}
    ${field('Page Title', textInput('hero.title', d.hero?.title))}
    ${field('Subtitle / Description', textArea('hero.subtitle', d.hero?.subtitle))}
  `);
  let areasHTML = (d.areas || []).map((a, i) => `
    <div class="repeater-item">
      <div class="repeater-item-header">
        <span class="repeater-item-label">${a.number || i+1}. ${a.title || 'Area'}</span>
      </div>
      <div class="two-col">
        ${field('Number / Badge', textInput(`areas.${i}.number`, a.number))}
        ${field('Title', textInput(`areas.${i}.title`, a.title))}
      </div>
      ${field('Description', textArea(`areas.${i}.description`, a.description))}
      <p style="font-size:.74rem;color:var(--text-muted);margin:16px 0 6px;font-weight:700;display:flex;align-items:center;gap:6px"><i class="fa-solid fa-file-pdf" style="color:var(--red)"></i> Primary Document</p>
      <div class="two-col">
        ${field('PDF File', pdfField(`areas.${i}.pdf`, a.pdf ?? ''))}
        ${field('Tab Label', textInput(`areas.${i}.pdf_label`, a.pdf_label ?? '', 'e.g. Compliance Report'))}
      </div>
      <p style="font-size:.74rem;color:var(--text-muted);margin:16px 0 6px;font-weight:700;display:flex;align-items:center;gap:6px"><i class="fa-solid fa-file-lines" style="color:var(--gold-dark)"></i> Additional Documents (extra tabs alongside the primary)</p>
      ${renderPdfsRepeater(a.pdfs, 'areas.' + i + '.pdfs', true)}
    </div>`).join('');
  html += section('Accreditation Area Cards (10 Fixed)', areasHTML);
  html += section('Recommendation', `
    ${field('Title', textInput('recommendation.title', d.recommendation?.title ?? 'Recommendation'))}
    ${field('Description', textArea('recommendation.description', d.recommendation?.description))}
    ${field('PDF File', pdfField('recommendation.pdf', d.recommendation?.pdf ?? ''))}
    ${field('PDF Label (modal title)', textInput('recommendation.pdf_label', d.recommendation?.pdf_label))}
  `);
  document.getElementById('admin-scroll').innerHTML = html;
}

// ══════════════════════════════════════════════════════════════════════════════
// RECOMMENDATIONS — consolidated editor (reads from each compliance JSON)
// ══════════════════════════════════════════════════════════════════════════════

function renderRecommendations() {
  const programs = [
    { key: 'bsme-compliance',     label: 'BSME',     icon: 'fa-gear' },
    { key: 'bsee-compliance',     label: 'BSEE',     icon: 'fa-bolt' },
    { key: 'bsece-compliance',    label: 'BSECE',    icon: 'fa-microchip' },
    { key: 'bseden-compliance',   label: 'BSEDEN',   icon: 'fa-book-open' },
    { key: 'bsba-hrm-compliance', label: 'BSBA-HRM', icon: 'fa-briefcase' },
  ];
  let html = '<p style="font-size:.8rem;color:var(--text-muted);margin:0 0 20px">Each program stores its recommendation in the compliance JSON. Use the individual Save buttons below.</p>';
  programs.forEach(function (prog) {
    const rec = ((allData[prog.key] || {}).recommendation) || {};
    html += `
      <div class="cms-section" data-rec-section="${esc(prog.key)}">
        <div class="cms-section-header open" onclick="toggleSection(this)">
          <h3><i class="fa-solid ${prog.icon}" style="margin-right:8px;color:var(--gold-dark)"></i>${prog.label} — Recommendation</h3>
          <i class="fa-solid fa-chevron-down chevron"></i>
        </div>
        <div class="cms-section-body open">
          ${field('Title', `<input type="text" class="cms-input" data-rec-path="title" value="${esc(rec.title || 'Recommendation')}" placeholder="Recommendation" />`)}
          ${field('Description', `<textarea class="cms-textarea" data-rec-path="description">${escText(rec.description)}</textarea>`)}
          ${field('PDF File', `<div style="display:flex;gap:7px;align-items:center"><input type="text" class="cms-input" data-rec-path="pdf" value="${esc(rec.pdf || '')}" placeholder="Select or upload PDF" style="flex:1" /><button type="button" class="media-upload-btn" onclick="openMediaPicker(this.previousElementSibling,'pdfs')"><i class="fa-solid fa-cloud-arrow-up"></i> Upload</button></div>`)}
          ${field('PDF Label (modal title)', `<input type="text" class="cms-input" data-rec-path="pdf_label" value="${esc(rec.pdf_label || '')}" placeholder="e.g. ${prog.label} Recommendation" />`)}
          <div style="margin-top:16px">
            <button class="save-btn" onclick="saveRecommendation('${prog.key}','${prog.label}',this)" style="min-width:180px">
              <i class="fa-solid fa-floppy-disk"></i> Save ${prog.label}
            </button>
          </div>
        </div>
      </div>`;
  });
  document.getElementById('admin-scroll').innerHTML = html;
}

async function saveRecommendation(progKey, label, btn) {
  const section = btn.closest('[data-rec-section]');
  const data    = JSON.parse(JSON.stringify(allData[progKey] || {}));
  if (!data.recommendation) data.recommendation = {};
  section.querySelectorAll('[data-rec-path]').forEach(function (el) {
    data.recommendation[el.dataset.recPath] = el.value;
  });
  btn.disabled = true;
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving…';
  try {
    const res  = await fetch('cms-save.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
      body: JSON.stringify({ page: progKey, version: pageVersions[progKey] ?? 0, data }),
    });
    const json = await res.json();
    if (json.ok) {
      pageVersions[progKey] = json.version;
      allData[progKey] = data;
      btn.innerHTML = '<i class="fa-solid fa-check"></i> Saved!';
    } else {
      btn.innerHTML = '<i class="fa-solid fa-times"></i> Error — ' + (json.error || 'unknown');
    }
  } catch (e) {
    btn.innerHTML = '<i class="fa-solid fa-times"></i> Network error';
  }
  setTimeout(function () {
    btn.disabled = false;
    btn.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Save ' + label;
  }, 2500);
}

// ══════════════════════════════════════════════════════════════════════════════
// MEDIA PICKER
// ══════════════════════════════════════════════════════════════════════════════

let _mpTarget = null;
let _mpTab    = 'all';

function acceptFor(type) {
  if (type === 'images') return 'image/*';
  if (type === 'pdfs')   return '.pdf,application/pdf';
  if (type === 'videos') return 'video/mp4,video/webm,video/quicktime';
  return 'image/*,.pdf,video/mp4,video/webm,video/quicktime';
}

function openMediaPicker(inputEl, type = 'all') {
  _mpTarget = inputEl;
  _mpTab    = type === 'all' ? 'all' : type;
  document.querySelectorAll('.mp-tab').forEach(t => t.classList.toggle('active', t.dataset.tab === _mpTab));
  document.getElementById('mp-file-input').accept = acceptFor(_mpTab);
  document.getElementById('media-picker-overlay').classList.add('open');
  document.body.style.overflow = 'hidden';
  loadMpGrid(_mpTab);
}

function closeMediaPicker() {
  document.getElementById('media-picker-overlay').classList.remove('open');
  document.body.style.overflow = '';
  _mpTarget = null;
}

function switchMpTab(tab) {
  _mpTab = tab;
  document.querySelectorAll('.mp-tab').forEach(t => t.classList.toggle('active', t.dataset.tab === tab));
  document.getElementById('mp-file-input').accept = acceptFor(tab);
  loadMpGrid(tab);
}

async function loadMpGrid(filter) {
  const grid = document.getElementById('mp-grid');
  grid.innerHTML = '<div class="media-empty"><i class="fa-solid fa-spinner fa-spin"></i><p>Loading…</p></div>';
  try {
    const res  = await fetch('media-list.php');
    const json = await res.json();
    if (!json.ok) throw new Error(json.error);
    let files = json.files || [];
    if (filter !== 'all') files = files.filter(f => f.type === filter);
    if (!files.length) {
      grid.innerHTML = '<div class="media-empty"><i class="fa-solid fa-photo-film"></i><p>No files yet. Use the area above to upload.</p></div>';
      return;
    }
    grid.innerHTML = '<div class="media-grid">' + files.map(f => {
      const isImg = f.type === 'images';
      const thumb = isImg
        ? `<img src="${f.path}" alt="${esc(f.name)}" onerror="this.parentElement.innerHTML='<div class=\\'media-item-ico pdf\\'><i class=\\'fa-solid fa-image\\'></i></div>'" />`
        : `<div class="media-item-ico ${f.type==='pdfs'?'pdf':'video'}"><i class="fa-solid ${f.type==='pdfs'?'fa-file-pdf':'fa-film'}"></i></div>`;
      return `<div class="media-item" onclick="mpSelect('${f.path}')">
        ${thumb}
        <div class="media-item-nm" title="${esc(f.name)}">${esc(f.name)}</div>
        <div class="media-item-use"><i class="fa-solid fa-check"></i> Use this</div>
      </div>`;
    }).join('') + '</div>';
  } catch(err) {
    grid.innerHTML = `<div class="media-empty"><i class="fa-solid fa-triangle-exclamation"></i><p>${err.message}</p></div>`;
  }
}

function mpSelect(path) {
  if (!_mpTarget) return;
  _mpTarget.value = path;
  _mpTarget.dispatchEvent(new Event('input', { bubbles: true }));
  closeMediaPicker();
}

function mpDragOver(e)  { e.preventDefault(); e.currentTarget.classList.add('drag-over'); }
function mpDragLeave(e) { e.currentTarget.classList.remove('drag-over'); }
function handleMpDrop(e) {
  e.preventDefault();
  e.currentTarget.classList.remove('drag-over');
  if (e.dataTransfer.files[0]) mpUpload(e.dataTransfer.files[0]);
}
function mpFileChosen(input) { if (input.files[0]) mpUpload(input.files[0]); }

function mpUpload(file, forLibrary = false) {
  const fd = new FormData();
  fd.append('file', file);
  fd.append('_csrf', CSRF_TOKEN);
  const progWrap = document.getElementById('mp-prog-wrap');
  const progBar  = document.getElementById('mp-prog-bar');
  const progLbl  = document.getElementById('mp-prog-lbl');
  if (progWrap) progWrap.hidden = false;
  return new Promise((resolve) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', 'upload.php');
    xhr.upload.onprogress = (ev) => {
      if (!ev.lengthComputable) return;
      const pct = Math.round((ev.loaded / ev.total) * 100);
      if (progBar) progBar.style.width = pct + '%';
      if (progLbl) progLbl.textContent = `Uploading "${file.name}" — ${pct}%`;
    };
    xhr.onload = () => {
      if (progWrap) progWrap.hidden = true;
      if (progBar)  progBar.style.width = '0';
      try {
        const json = JSON.parse(xhr.responseText);
        if (json.ok) {
          const expectedType = (!forLibrary && _mpTab !== 'all') ? _mpTab : null;
          if (expectedType && json.type !== expectedType) {
            showToast(`Wrong file type — expected ${expectedType.slice(0,-1)}, got ${json.type.slice(0,-1)}. File saved to Media Library.`, 'error');
            loadMpGrid(_mpTab);
          } else if (forLibrary) {
            showToast('Uploaded: ' + json.name, 'success');
            renderMediaLibrary();
          } else {
            mpSelect(json.path);
          }
          resolve(json);
        } else {
          showToast('Upload failed: ' + json.error, 'error');
        }
      } catch(e) { showToast('Upload error', 'error'); }
    };
    xhr.onerror = () => { if (progWrap) progWrap.hidden = true; showToast('Network error during upload', 'error'); };
    xhr.send(fd);
  });
}

// ── Media Library Page ────────────────────────────────────────────────────────
let mlAllFiles   = [];
let mlShownFiles = [];
let mlView       = localStorage.getItem('mlView') || 'grid';
let mlSort       = localStorage.getItem('mlSort') || 'date-desc';
let mlSearch     = '';
let mlTab        = 'all';

/* Inject preview modal once into body */
(function () {
  if (document.getElementById('ml-preview')) return;
  const m = document.createElement('div');
  m.id = 'ml-preview';
  m.innerHTML = `
    <button class="ml-preview-close" onclick="mlClosePreview()"><i class="fa-solid fa-xmark"></i></button>
    <div class="ml-preview-inner">
      <div id="ml-preview-content"></div>
      <div class="ml-preview-bar">
        <button class="ml-preview-nav" id="ml-prev-btn" onclick="mlNavPreview(-1)"><i class="fa-solid fa-chevron-left"></i></button>
        <span class="ml-preview-counter" id="ml-prev-counter"></span>
        <button class="ml-preview-nav" id="ml-next-btn" onclick="mlNavPreview(1)"><i class="fa-solid fa-chevron-right"></i></button>
      </div>
      <div class="ml-preview-info" id="ml-preview-info"></div>
    </div>`;
  document.body.appendChild(m);
  m.addEventListener('click', e => { if (e.target === m) mlClosePreview(); });
  document.addEventListener('keydown', e => {
    if (!document.getElementById('ml-preview').classList.contains('open')) return;
    if (e.key === 'Escape')      mlClosePreview();
    if (e.key === 'ArrowLeft')   mlNavPreview(-1);
    if (e.key === 'ArrowRight')  mlNavPreview(1);
  });
})();

let mlPreviewIdx = 0;

function mlOpenPreview(idx) {
  mlPreviewIdx = idx;
  mlRenderPreview();
  document.getElementById('ml-preview').classList.add('open');
  document.body.style.overflow = 'hidden';
}
function mlClosePreview() {
  document.getElementById('ml-preview').classList.remove('open');
  document.body.style.overflow = '';
  setTimeout(() => { const c = document.getElementById('ml-preview-content'); if (c) c.innerHTML = ''; }, 300);
}
function mlNavPreview(dir) {
  mlPreviewIdx = (mlPreviewIdx + dir + mlShownFiles.length) % mlShownFiles.length;
  mlRenderPreview();
}
function mlRenderPreview() {
  const f   = mlShownFiles[mlPreviewIdx];
  if (!f) return;
  const sz  = f.size > 1048576 ? (f.size/1048576).toFixed(1)+' MB' : Math.round(f.size/1024)+' KB';
  const c   = document.getElementById('ml-preview-content');
  if (f.type === 'images') {
    c.innerHTML = `<img class="ml-preview-img" src="${esc(f.path)}" alt="${esc(f.name)}" />`;
  } else if (f.type === 'videos') {
    c.innerHTML = `<video class="ml-preview-video" src="${esc(f.path)}" controls autoplay></video>`;
  } else {
    c.innerHTML = `<iframe class="ml-preview-pdf" src="${esc(f.path)}"></iframe>`;
  }
  document.getElementById('ml-preview-info').textContent = f.name + ' · ' + sz;
  document.getElementById('ml-prev-counter').textContent = (mlPreviewIdx+1) + ' / ' + mlShownFiles.length;
  document.getElementById('ml-prev-btn').disabled = mlShownFiles.length < 2;
  document.getElementById('ml-next-btn').disabled = mlShownFiles.length < 2;
}

async function mlRename(path, name, nameEl) {
  const extIdx = name.lastIndexOf('.');
  const ext  = extIdx > -1 ? name.slice(extIdx + 1) : '';
  const base = extIdx > -1 ? name.slice(0, extIdx) : name;
  const inp  = document.createElement('input');
  inp.type      = 'text';
  inp.className = 'ml-rename-input';
  inp.value     = base;
  nameEl.replaceWith(inp);
  inp.focus();
  inp.select();
  async function commit() {
    const newBase = inp.value.trim();
    if (!newBase || newBase === base) { inp.replaceWith(nameEl); return; }
    const fd = new FormData();
    fd.append('old_path', path);
    fd.append('new_name', newBase + (ext ? '.' + ext : ''));
    fd.append('_csrf', CSRF_TOKEN);
    try {
      const res  = await fetch('rename.php', { method:'POST', body:fd });
      const json = await res.json();
      if (json.ok) { showToast('Renamed to ' + json.new_name, 'success'); renderMediaLibrary(mlTab); }
      else { showToast('Rename failed: ' + (json.error||'Error'), 'error'); inp.replaceWith(nameEl); }
    } catch(e) { showToast('Network error', 'error'); inp.replaceWith(nameEl); }
  }
  inp.addEventListener('blur', commit);
  inp.addEventListener('keydown', e => {
    if (e.key === 'Enter')  { e.preventDefault(); inp.blur(); }
    if (e.key === 'Escape') { inp.replaceWith(nameEl); }
  });
}

function mlSetView(v) {
  mlView = v;
  localStorage.setItem('mlView', v);
  document.querySelectorAll('.ml-view-btn').forEach(b => b.classList.toggle('active', b.dataset.view === v));
  renderMlGrid();
}
function mlSetSort(v) {
  mlSort = v;
  localStorage.setItem('mlSort', v);
  renderMlGrid();
}
function mlSetSearch(v) {
  mlSearch = v.toLowerCase();
  renderMlGrid();
}

function mlApplyFilters(files) {
  let out = mlTab === 'all' ? files : files.filter(f => f.type === mlTab);
  if (mlSearch) out = out.filter(f => f.name.toLowerCase().includes(mlSearch));
  out = [...out].sort((a, b) => {
    if (mlSort === 'name-asc')   return a.name.localeCompare(b.name);
    if (mlSort === 'name-desc')  return b.name.localeCompare(a.name);
    if (mlSort === 'size-desc')  return b.size - a.size;
    if (mlSort === 'size-asc')   return a.size - b.size;
    if (mlSort === 'date-asc')   return (a.mtime||0) - (b.mtime||0);
    return (b.mtime||0) - (a.mtime||0); // date-desc default
  });
  return out;
}

function mlCardHTML(f, i) {
  const isImg = f.type === 'images';
  const isPdf = f.type === 'pdfs';
  const isVid = f.type === 'videos';
  const sz    = f.size > 1048576 ? (f.size/1048576).toFixed(1)+' MB' : Math.round(f.size/1024)+' KB';
  const icon  = isImg ? 'fa-expand' : isVid ? 'fa-play' : 'fa-eye';
  const thumbInner = isImg
    ? `<img src="${esc(f.path)}" alt="${esc(f.name)}" onerror="this.parentElement.innerHTML='<div class=\\'ml-big-item-ico pdf\\'><i class=\\'fa-solid fa-image\\'></i></div>'" />`
    : `<div class="ml-big-item-ico ${isPdf?'pdf':'video'}"><i class="fa-solid ${isPdf?'fa-file-pdf':'fa-film'}"></i></div>`;
  const actions = `
    <div class="ml-item-actions">
      <button class="ml-action-btn" title="Copy path" onclick="navigator.clipboard.writeText('${esc(f.path)}').then(()=>showToast('Path copied!','success'))"><i class="fa-solid fa-copy"></i></button>
      <button class="ml-action-btn" title="Rename" onclick="mlRename('${esc(f.path)}','${esc(f.name)}',this.closest('.ml-big-item,.ml-list-item').querySelector('.ml-name-el'))"><i class="fa-solid fa-pencil"></i></button>
      <a class="ml-action-btn" title="Download" href="${esc(f.path)}" download="${esc(f.name)}"><i class="fa-solid fa-download"></i></a>
      <button class="ml-action-btn danger" title="Archive" onclick="archiveFile('${esc(f.path)}','${esc(f.name)}')"><i class="fa-solid fa-box-archive"></i></button>
    </div>`;
  if (mlView === 'list') {
    const listThumb = isImg
      ? `<img src="${esc(f.path)}" alt="" onerror="this.style.display='none'" />`
      : `<i class="fa-solid ${isPdf?'fa-file-pdf':'fa-film'}"></i>`;
    return `<div class="ml-list-item">
      <div class="ml-list-thumb ${isPdf?'pdf':isVid?'video':''}" onclick="mlOpenPreview(${i})">${listThumb}</div>
      <div class="ml-list-name ml-name-el" title="${esc(f.name)}">${esc(f.name)}</div>
      <div class="ml-list-meta">${sz}</div>
      <div class="ml-list-actions">${actions}</div>
    </div>`;
  }
  return `<div class="ml-big-item">
    <div class="ml-thumb-wrap" onclick="mlOpenPreview(${i})">
      ${thumbInner}
      <div class="ml-thumb-overlay"><i class="fa-solid ${icon}"></i></div>
    </div>
    <div class="ml-big-item-info">
      <div class="ml-big-item-name ml-name-el" title="${esc(f.name)}">${esc(f.name)}</div>
      <div class="ml-big-item-meta">${sz}</div>
      ${actions}
    </div>
  </div>`;
}

function renderMlGrid() {
  const shown = mlShownFiles = mlApplyFilters(mlAllFiles);
  const wrap  = mlView === 'grid' ? 'ml-big-grid' : 'ml-list-view';
  const gridEl = document.getElementById('ml-grid-area');
  if (!gridEl) return;
  gridEl.innerHTML = shown.length
    ? `<div class="${wrap}">${shown.map((f, i) => mlCardHTML(f, i)).join('')}</div>`
    : `<div class="media-empty"><i class="fa-solid fa-photo-film"></i><p>No files match.</p></div>`;
}

function mlTabsHTML(active) {
  const tabs = [
    { id:'all',    label:'All' },
    { id:'images', label:'Images' },
    { id:'pdfs',   label:'PDFs' },
    { id:'videos', label:'Videos' },
  ];
  return tabs.map(t => `<button class="ml-tab-btn ${active===t.id?'active':''}" onclick="mlTab='${t.id}';renderMlGrid();document.querySelectorAll('.ml-tab-btn').forEach(b=>b.classList.remove('active'));this.classList.add('active')">${t.label}</button>`).join('')
    + `<button class="ml-tab-btn recycle-tab ${active==='recycle'?'active':''}" onclick="renderRecycleBin()"><i class="fa-solid fa-trash-can" style="margin-right:4px"></i>Recycle Bin</button>`;
}

async function renderMediaLibrary(activeTab = 'all') {
  mlTab = activeTab;
  const scroll = document.getElementById('admin-scroll');
  scroll.innerHTML = '<div class="media-empty"><i class="fa-solid fa-spinner fa-spin"></i><p>Loading…</p></div>';
  try {
    const res  = await fetch('media-list.php');
    const json = await res.json();
    mlAllFiles = json.files || [];
  } catch(e) { mlAllFiles = []; }

  scroll.innerHTML = `
    <div class="ml-page-hd">
      <h3><i class="fa-solid fa-photo-film" style="color:var(--maroon);margin-right:8px"></i>Media Library</h3>
      <span style="color:var(--text-muted);font-size:.8rem">${mlAllFiles.length} file${mlAllFiles.length!==1?'s':''} total</span>
    </div>
    <div class="ml-upzone" id="ml-upzone"
      ondrop="mlDrop(event)" ondragover="mpDragOver(event)" ondragleave="mpDragLeave(event)">
      <input type="file" id="ml-file-input" multiple accept="image/*,.pdf,video/mp4,video/webm" onchange="mlFileInput(this)" />
      <i class="fa-solid fa-cloud-arrow-up"></i>
      <p>Drag &amp; drop images, PDFs, or videos here</p>
      <p style="font-size:.72rem;margin-top:3px;opacity:.7">JPG · PNG · WebP · PDF · MP4 · WebM — max 80 MB each</p>
      <span class="ml-upzone-btn"><i class="fa-solid fa-folder-open"></i> Browse Files</span>
    </div>
    <div class="ml-tabs-row">${mlTabsHTML(activeTab)}</div>
    <div class="ml-controls">
      <div class="ml-search-wrap">
        <input class="ml-search" type="search" placeholder="Search files…" oninput="mlSetSearch(this.value)" value="${esc(mlSearch)}" />
        <i class="fa-solid fa-magnifying-glass"></i>
      </div>
      <select class="ml-sort-sel" onchange="mlSetSort(this.value)">
        <option value="date-desc" ${mlSort==='date-desc'?'selected':''}>Newest first</option>
        <option value="date-asc"  ${mlSort==='date-asc' ?'selected':''}>Oldest first</option>
        <option value="name-asc"  ${mlSort==='name-asc' ?'selected':''}>Name A – Z</option>
        <option value="name-desc" ${mlSort==='name-desc'?'selected':''}>Name Z – A</option>
        <option value="size-desc" ${mlSort==='size-desc'?'selected':''}>Largest first</option>
        <option value="size-asc"  ${mlSort==='size-asc' ?'selected':''}>Smallest first</option>
      </select>
      <div class="ml-view-btns">
        <button class="ml-view-btn ${mlView==='grid'?'active':''}" data-view="grid" title="Grid view" onclick="mlSetView('grid')"><i class="fa-solid fa-grip"></i></button>
        <button class="ml-view-btn ${mlView==='list'?'active':''}" data-view="list" title="List view" onclick="mlSetView('list')"><i class="fa-solid fa-list"></i></button>
      </div>
    </div>
    <div id="ml-grid-area"></div>`;

  renderMlGrid();
}

async function mlDrop(e) {
  e.preventDefault();
  e.currentTarget.classList.remove('drag-over');
  for (const file of e.dataTransfer.files) { await mlUploadFile(file); }
}
async function mlFileInput(input) {
  for (const file of input.files) { await mlUploadFile(file); }
}
async function mlUploadFile(file) {
  const fd = new FormData();
  fd.append('file', file);
  fd.append('_csrf', CSRF_TOKEN);
  try {
    const res  = await fetch('upload.php', { method: 'POST', body: fd });
    const json = await res.json();
    if (json.ok) showToast('Uploaded: ' + json.name, 'success');
    else         showToast('Failed: ' + json.error, 'error');
  } catch(e) { showToast('Network error', 'error'); }
  renderMediaLibrary();
}

// ── Archive / Recycle Bin ─────────────────────────────────────────────────────
async function archiveFile(path, name) {
  if (!confirm(`Archive "${name}"?\n\nIt will move to the Recycle Bin and be permanently deleted after 30 days if not restored.`)) return;
  const fd = new FormData();
  fd.append('action', 'archive');
  fd.append('path', path);
  fd.append('_csrf', CSRF_TOKEN);
  try {
    const res  = await fetch('archive.php', { method: 'POST', body: fd });
    const json = await res.json();
    if (json.ok) { showToast('Archived to Recycle Bin', 'success'); renderMediaLibrary(); }
    else         showToast('Archive failed: ' + (json.error || 'Unknown error'), 'error');
  } catch(e) { showToast('Network error', 'error'); }
}

async function restoreFile(filename) {
  const fd = new FormData();
  fd.append('action', 'restore');
  fd.append('filename', filename);
  fd.append('_csrf', CSRF_TOKEN);
  try {
    const res  = await fetch('archive.php', { method: 'POST', body: fd });
    const json = await res.json();
    if (json.ok) { showToast('File restored!', 'success'); renderRecycleBin(); }
    else         showToast('Restore failed: ' + (json.error || 'Unknown error'), 'error');
  } catch(e) { showToast('Network error', 'error'); }
}

async function deletePermFile(filename) {
  if (!confirm('Permanently delete this file? This cannot be undone.')) return;
  const fd = new FormData();
  fd.append('action', 'delete');
  fd.append('filename', filename);
  fd.append('_csrf', CSRF_TOKEN);
  try {
    const res  = await fetch('archive.php', { method: 'POST', body: fd });
    const json = await res.json();
    if (json.ok) { showToast('File permanently deleted', 'success'); renderRecycleBin(); }
    else         showToast('Delete failed: ' + (json.error || 'Unknown error'), 'error');
  } catch(e) { showToast('Network error', 'error'); }
}

async function renderRecycleBin() {
  const scroll = document.getElementById('admin-scroll');
  scroll.innerHTML = `
    <div class="ml-page-hd">
      <h3><i class="fa-solid fa-trash-can" style="color:var(--red);margin-right:8px"></i>Recycle Bin</h3>
      <span style="color:var(--text-muted);font-size:.8rem">Files auto-delete after 30 days</span>
    </div>
    <div class="ml-tabs-row">${mlTabsHTML('recycle')}</div>
    <div id="recycle-list"><div class="media-empty"><i class="fa-solid fa-spinner fa-spin"></i><p>Loading…</p></div></div>`;

  let items = [];
  try {
    const res  = await fetch('archive.php?action=list');
    const json = await res.json();
    items = json.files || [];
  } catch(e) {}

  const list = document.getElementById('recycle-list');
  if (!items.length) {
    list.innerHTML = '<div class="media-empty"><i class="fa-solid fa-trash-can"></i><p>The recycle bin is empty.</p></div>';
    return;
  }

  list.innerHTML = items.map(item => {
    const expiresAt = new Date(item.expires_at);
    const daysLeft  = Math.ceil((expiresAt - Date.now()) / 86400000);
    const cls = daysLeft <= 3 ? 'urgent' : daysLeft <= 10 ? 'warn' : 'ok';
    const ext = (item.original_path || '').split('.').pop().toLowerCase();
    const isImg = ['jpg','jpeg','png','gif','webp','svg','bmp'].includes(ext);
    const isPdf = ext === 'pdf';
    const thumb = isImg
      ? `<div class="recycle-thumb"><img src="assets/uploads/recycle/${esc(item.filename)}" alt="" onerror="this.parentElement.className='recycle-thumb pdf';this.remove();this.parentElement.innerHTML='<i class=\\'fa-solid fa-image\\'></i>'" /></div>`
      : `<div class="recycle-thumb ${isPdf?'pdf':'video'}"><i class="fa-solid ${isPdf?'fa-file-pdf':'fa-film'}"></i></div>`;
    return `<div class="recycle-item">
      ${thumb}
      <div class="recycle-info">
        <div class="recycle-name" title="${esc(item.filename)}">${esc(item.filename)}</div>
        <div class="recycle-orig" title="${esc(item.original_path)}">${esc(item.original_path)}</div>
      </div>
      <span class="recycle-days ${cls}">${daysLeft > 0 ? daysLeft + 'd left' : 'Expiring'}</span>
      <div class="recycle-actions">
        <button class="restore-btn" onclick="restoreFile('${esc(item.filename)}')"><i class="fa-solid fa-rotate-left"></i> Restore</button>
        <button class="delete-perm-btn" onclick="deletePermFile('${esc(item.filename)}')"><i class="fa-solid fa-trash"></i> Delete</button>
      </div>
    </div>`;
  }).join('');
}

// ── Init ──────────────────────────────────────────────────────────────────────
renderDashboard();
</script>
<?php endif; ?>
</body>
</html>
