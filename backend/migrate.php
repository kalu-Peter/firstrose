<?php
/**
 * CLI: run database migrations and optionally create an admin.
 *
 *   php backend/migrate.php
 *   php backend/migrate.php --create-admin=<username> --password=<pw> [--name="Full Name"] [--email=a@b.c]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/migrate.php';

$db  = get_db();
$log = run_migrations($db);
echo $log ? implode(PHP_EOL, $log) . PHP_EOL : 'Schema already up to date.' . PHP_EOL;

$opts = getopt('', ['create-admin:', 'password:', 'name::', 'email::']);
if (!empty($opts['create-admin'])) {
    $username = trim($opts['create-admin']);
    $password = $opts['password'] ?? '';
    if (strlen($password) < 8) {
        fwrite(STDERR, "Password must be at least 8 characters (--password=...)\n");
        exit(1);
    }
    $stmt = $db->prepare(
        "INSERT INTO admins (username, name, email, password_hash, role, is_active)
         VALUES (?, ?, ?, ?, 'admin', 1)
         ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), is_active = 1,
                                 failed_attempts = 0, locked_until = NULL"
    );
    $stmt->execute([$username, $opts['name'] ?? $username, $opts['email'] ?? null, password_hash($password, PASSWORD_DEFAULT)]);
    echo "Admin '$username' is ready." . PHP_EOL;
}
