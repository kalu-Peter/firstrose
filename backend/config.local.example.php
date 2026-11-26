<?php
/**
 * Copy to config.local.php (git-ignored). Anything defined here overrides config.php.
 */

// ── PRODUCTION (cPanel) — the only line you must set ─────────────────────────
// define('SMTP_PASS', 'password-of-booking@firstrose.co.ke');
// Optional: also alert a personal inbox about new bookings
// define('ADMIN_NOTIFY_EMAILS', 'booking@firstrose.co.ke,you@gmail.com');

// ── LOCAL DEVELOPMENT (XAMPP) ────────────────────────────────────────────────
// define('DB_HOST', '127.0.0.1');
// define('DB_NAME', 'firstrose_db');
// define('DB_USER', 'root');
// define('DB_PASS', '');
// define('CORS_ALLOW_LOCALHOST', true);
// define('SITE_URL', 'http://localhost:8080');
// define('MAIL_DRIVER', 'log');      // emails saved to backend/storage/mail/
