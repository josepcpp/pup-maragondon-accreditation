<?php
/**
 * users.php — manage editor accounts.
 *
 * Usage:
 *   php users.php --list
 *   php users.php --add <username>
 *   php users.php --passwd <username>
 *   php users.php --disable <username>
 *   php users.php --enable  <username>
 *   php users.php --seed              create the first account from config.php
 *
 * Accounts are never deleted, only disabled: pages.updated_by and
 * content_revisions.saved_by reference the username, and a departed editor's
 * name should stay attached to the work they did.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}

require_once __DIR__ . '/db.php';

const MIN_PASSWORD_LENGTH = 12;

function prompt(string $label, string $default = ''): string
{
    echo $label . ($default !== '' ? " [$default]" : '') . ': ';
    $v = trim((string) fgets(STDIN));
    return $v === '' ? $default : $v;
}

function promptPassword(): string
{
    while (true) {
        echo 'Password (min ' . MIN_PASSWORD_LENGTH . " chars): ";
        $p = rtrim((string) fgets(STDIN), "\r\n");
        if (strlen($p) < MIN_PASSWORD_LENGTH) {
            echo "  Too short.\n";
            continue;
        }
        echo 'Confirm: ';
        if (rtrim((string) fgets(STDIN), "\r\n") !== $p) {
            echo "  Does not match.\n";
            continue;
        }
        return $p;
    }
}

function validUsername(string $u): bool
{
    return (bool) preg_match('/^[a-z0-9._-]{3,64}$/i', $u);
}

try {
    $pdo = cms_db();
} catch (Throwable $e) {
    fwrite(STDERR, "Database connection failed: " . $e->getMessage() . "\n");
    exit(1);
}

if (!$pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn()) {
    fwrite(STDERR, "Table 'users' does not exist. Apply the schema first:\n");
    fwrite(STDERR, "  mysql -u root " . DB_NAME . " < schema.sql\n");
    exit(1);
}

$args   = array_slice($argv, 1);
$flag   = $args[0] ?? '--list';
$target = $args[1] ?? '';

function findUser(PDO $pdo, string $username): ?array
{
    $st = $pdo->prepare('SELECT * FROM users WHERE username = ?');
    $st->execute([$username]);
    return $st->fetch() ?: null;
}

switch ($flag) {

    case '--list':
        $rows = $pdo->query('SELECT username, display_name, is_active, created_at, last_login_at
                             FROM users ORDER BY username')->fetchAll();
        if (!$rows) {
            echo "No accounts yet. Create the first one with:  php users.php --seed\n";
            exit(0);
        }
        printf("%-18s %-26s %-9s %-20s %s\n", 'USERNAME', 'NAME', 'STATUS', 'CREATED', 'LAST LOGIN');
        foreach ($rows as $r) {
            printf(
                "%-18s %-26s %-9s %-20s %s\n",
                $r['username'],
                mb_strimwidth($r['display_name'], 0, 26, '…'),
                $r['is_active'] ? 'active' : 'disabled',
                $r['created_at'],
                $r['last_login_at'] ?? 'never'
            );
        }
        break;

    case '--seed':
        if ($pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
            fwrite(STDERR, "Accounts already exist — use --add instead.\n");
            exit(1);
        }
        require_once __DIR__ . '/config.php';

        // Reuse the existing password hash so the current password keeps working;
        // it just needs a username alongside it now.
        if (defined('CMS_PASSWORD_HASH') && CMS_PASSWORD_HASH !== '') {
            $hash = CMS_PASSWORD_HASH;
            echo "Seeding the first account from the password already in config.php.\n";
        } else {
            $hash = password_hash(promptPassword(), PASSWORD_DEFAULT);
        }

        $username = prompt('Username', 'admin');
        if (!validUsername($username)) {
            fwrite(STDERR, "Invalid username. Use 3-64 letters, digits, dot, dash or underscore.\n");
            exit(1);
        }
        $display = prompt('Display name', 'Administrator');

        $pdo->prepare('INSERT INTO users (username, password_hash, display_name) VALUES (?, ?, ?)')
            ->execute([$username, $hash, $display]);

        echo "Created '$username'. Sign in with that username and your existing password.\n";
        echo "You can now remove CMS_PASSWORD_HASH from config.php.\n";
        break;

    case '--add':
        if (!validUsername($target)) {
            fwrite(STDERR, "Usage: php users.php --add <username>  (3-64 letters, digits, . - _)\n");
            exit(1);
        }
        if (findUser($pdo, $target)) {
            fwrite(STDERR, "'$target' already exists.\n");
            exit(1);
        }
        $display = prompt('Display name', $target);
        $hash    = password_hash(promptPassword(), PASSWORD_DEFAULT);

        $pdo->prepare('INSERT INTO users (username, password_hash, display_name) VALUES (?, ?, ?)')
            ->execute([$target, $hash, $display]);
        echo "Created '$target'.\n";
        break;

    case '--passwd':
        if (!findUser($pdo, $target)) { fwrite(STDERR, "No such account: '$target'\n"); exit(1); }
        $hash = password_hash(promptPassword(), PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE username = ?')->execute([$hash, $target]);
        echo "Password changed for '$target'.\n";
        break;

    case '--disable':
    case '--enable':
        $enable = ($flag === '--enable');
        if (!findUser($pdo, $target)) { fwrite(STDERR, "No such account: '$target'\n"); exit(1); }

        if (!$enable) {
            $active = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 1')->fetchColumn();
            if ($active <= 1) {
                fwrite(STDERR, "Refusing to disable the only active account — you would be locked out.\n");
                exit(1);
            }
        }
        $pdo->prepare('UPDATE users SET is_active = ? WHERE username = ?')
            ->execute([$enable ? 1 : 0, $target]);
        echo ($enable ? "Enabled" : "Disabled") . " '$target'.\n";
        break;

    default:
        fwrite(STDERR, "Unknown option: $flag\n");
        fwrite(STDERR, "Try: --list  --add <u>  --passwd <u>  --disable <u>  --enable <u>  --seed\n");
        exit(1);
}
