<?php
/**
 * Configuration.
 *
 * For local development create `config.local.php` next to this file (it is
 * git-ignored) — see `config.local.example.php`. Any constant defined there
 * wins over the defaults below.
 */

if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

/**
 * backend/.env (git-ignored) — server secrets in KEY=VALUE form:
 *   DB_HOST, DB_NAME, DB_USER, DB_PASS
 *   SMTP_HOST, SMTP_PORT, SMTP_USERNAME, SMTP_ENCRYPTION, SMTP_PASSWORD
 * config.local.php still wins if it defines the same setting.
 */
(function (): void {
    $file = __DIR__ . '/.env';
    if (!is_readable($file)) return;
    $env = [];
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        $env[$k] = preg_replace('/^(["\'])(.*)\1$/', '$2', $v);   // strip surrounding quotes
    }
    $map = [
        'DB_HOST'         => 'DB_HOST',
        'DB_NAME'         => 'DB_NAME',
        'DB_USER'         => 'DB_USER',
        'DB_PASS'         => 'DB_PASS',
        'SMTP_HOST'       => 'SMTP_HOST',
        'SMTP_PORT'       => 'SMTP_PORT',
        'SMTP_USERNAME'   => 'SMTP_USER',
        'SMTP_ENCRYPTION' => 'SMTP_SECURE',
        'SMTP_PASSWORD'   => 'SMTP_PASS',
        'MAIL_DRIVER'     => 'MAIL_DRIVER',
        'ADMIN_NOTIFY_EMAILS' => 'ADMIN_NOTIFY_EMAILS',
    ];
    foreach ($map as $key => $const) {
        if (!isset($env[$key]) || $env[$key] === '' || defined($const)) continue;
        if (in_array($env[$key], ['YOUR_EMAIL_PASSWORD', 'YOUR_DB_PASSWORD'], true)) continue;   // placeholders
        define($const, $key === 'SMTP_PORT' ? (int) $env[$key] : $env[$key]);
    }
})();


// ── Database (production defaults) ───────────────────────────────────────────
defined('DB_HOST') || define('DB_HOST', 'localhost');
defined('DB_NAME') || define('DB_NAME', 'firstros_firstrose_db');
defined('DB_USER') || define('DB_USER', 'firstros_alescas_firstrose');
defined('DB_PASS') || define('DB_PASS', 'L:.TwYhM6t32i2');

// ── Site ──────────────────────────────────────────────────────────────────────
defined('SITE_NAME') || define('SITE_NAME', 'Firstrose Villa');
defined('SITE_URL') || define('SITE_URL', 'https://firstrose.co.ke');        // used for links in emails
defined('CONTACT_PHONE') || define('CONTACT_PHONE', '+254 757 541 073');
// Shown in booking emails when set, e.g. '2:00 pm' / '10:00 am'
defined('CHECKIN_TIME') || define('CHECKIN_TIME', '');
defined('CHECKOUT_TIME') || define('CHECKOUT_TIME', '');

// ── Email ─────────────────────────────────────────────────────────────────────
// MAIL_DRIVER: 'smtp' (production, via the cPanel mailbox) | 'mail' (PHP mail())
//              'log'  (write emails to backend/storage/mail/ — local dev) | 'off'
defined('MAIL_DRIVER') || define('MAIL_DRIVER', 'smtp');
defined('MAIL_FROM') || define('MAIL_FROM', 'booking@firstrose.co.ke');
defined('MAIL_FROM_NAME') || define('MAIL_FROM_NAME', 'Firstrose Villa');
// Who receives "new booking" alerts (comma-separated)
defined('ADMIN_NOTIFY_EMAILS') || define('ADMIN_NOTIFY_EMAILS', 'booking@firstrose.co.ke,axel.susen@susensoftware.de');

// SMTP — cPanel defaults. SMTP_PASS must be set in config.local.php on the server.
defined('SMTP_HOST') || define('SMTP_HOST', 'mail.firstrose.co.ke');
defined('SMTP_PORT') || define('SMTP_PORT', 465);
defined('SMTP_SECURE') || define('SMTP_SECURE', 'ssl');                   // 'ssl' (465) or 'tls' (587)
defined('SMTP_USER') || define('SMTP_USER', 'booking@firstrose.co.ke');
defined('SMTP_PASS') || define('SMTP_PASS', '');
// Shared hosts sometimes present a certificate for the server hostname rather
// than mail.<domain>. Set false only if sending fails with a certificate error.
defined('SMTP_VERIFY_PEER') || define('SMTP_VERIFY_PEER', true);

// ── CORS ──────────────────────────────────────────────────────────────────────
// Comma-separated list of allowed frontend origins (no trailing slash).
defined('CORS_ORIGINS') || define('CORS_ORIGINS', getenv('FRONTEND_URL') ?: 'https://firstrose.co.ke,https://www.firstrose.co.ke');
// When true, any http://localhost:* / 127.0.0.1:* origin is also allowed.
defined('CORS_ALLOW_LOCALHOST') || define('CORS_ALLOW_LOCALHOST', false);

// ── Admin session ─────────────────────────────────────────────────────────────
defined('TOKEN_EXPIRY_HOURS') || define('TOKEN_EXPIRY_HOURS', 24);
defined('LOGIN_MAX_ATTEMPTS') || define('LOGIN_MAX_ATTEMPTS', 5);       // failed attempts before lock-out
defined('LOGIN_LOCK_MINUTES') || define('LOGIN_LOCK_MINUTES', 15);

// ── Business rules ────────────────────────────────────────────────────────────
defined('CURRENCY') || define('CURRENCY', 'KSH');
