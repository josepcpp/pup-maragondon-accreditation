<?php
/**
 * hash-password.php — generates the bcrypt hash for config.php.
 *
 * Usage:
 *   php hash-password.php                 (prompts for the password)
 *   php hash-password.php "my password"   (takes it as an argument)
 *
 * Copy the printed line into config.php. Command-line only — it refuses to run
 * over HTTP, and .htaccess blocks it as well.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}

$plain = $argv[1] ?? null;

if ($plain === null) {
    echo 'New admin password: ';
    $plain = trim((string) fgets(STDIN));
}

if ($plain === '') {
    fwrite(STDERR, "Password cannot be empty.\n");
    exit(1);
}
if (strlen($plain) < 12) {
    fwrite(STDERR, "Use at least 12 characters.\n");
    exit(1);
}

$hash = password_hash($plain, PASSWORD_DEFAULT);

if (!password_verify($plain, $hash)) {
    fwrite(STDERR, "Hash verification failed — do not use this output.\n");
    exit(1);
}

echo "\nPaste this line into config.php, replacing the existing one:\n\n";
echo "define('CMS_PASSWORD_HASH', '" . $hash . "');\n\n";
