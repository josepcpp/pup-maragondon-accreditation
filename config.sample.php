<?php
/**
 * config.sample.php — template for local configuration.
 *
 * Setup:
 *   1. cp config.sample.php config.php
 *   2. php hash-password.php
 *   3. paste the printed line into config.php, replacing the one below
 *
 * config.php is excluded from version control by .gitignore. Never commit it,
 * and never put a real hash in this sample file.
 */

// bcrypt hash of the admin password — generate it with hash-password.php.
// The plaintext password is never stored on disk.
define('CMS_PASSWORD_HASH', '');

// Content database. Create the schema and user with:  php migrate.php --setup
define('DB_HOST', 'localhost');
define('DB_NAME', 'pup_maragondon');
define('DB_USER', 'pupcms');
define('DB_PASS', '');
