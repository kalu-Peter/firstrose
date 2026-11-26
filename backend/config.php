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


// ── Database (production defaults) ───────────────────────────────────────────
defined('DB_HOST') || define('DB_HOST', 'localhost');
defined('DB_NAME') || define('DB_NAME', 'firstros_firstrose_db');
defined('DB_USER') || define('DB_USER', 'firstros_alescas_firstrose');
defined('DB_PASS') || define('DB_PASS', 'L:.TwYhM6t32i2');

// ── Email ─────────────────────────────────────────────────────────────────────
defined('ADMIN_EMAIL') || define('ADMIN_EMAIL', 'peterkalu41@gmail.com');
defined('FROM_EMAIL') || define('FROM_EMAIL', 'bookings@firstrosevilla.com');
defined('SITE_NAME') || define('SITE_NAME', 'Firstrose Villa');
defined('SEND_EMAILS') || define('SEND_EMAILS', true);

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
