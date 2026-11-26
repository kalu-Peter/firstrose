<?php
/**
 * Deployment check — open https://firstrose.co.ke/backend/db-check.php
 * Shows why the database / email setup isn't working. Never prints passwords.
 * DELETE THIS FILE once everything works.
 */
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/config.php';

$checks = [];
$add = function (string $status, string $title, string $detail = '') use (&$checks) {
    $checks[] = [$status, $title, $detail];
};

// ── Files ────────────────────────────────────────────────────────────────────
if (file_exists(__DIR__ . '/config.local.php')) {
    $add('bad', 'config.local.php is on the server',
        'This is the LOCAL development file (XAMPP database "root" with no password). It overrides the live settings. Delete backend/config.local.php from the server.');
}
$add(file_exists(__DIR__ . '/.env') ? 'ok' : 'warn', 'backend/.env ' . (file_exists(__DIR__ . '/.env') ? 'found' : 'not found'),
    file_exists(__DIR__ . '/.env') ? '' : 'Create it from .env.example with your database and email passwords.');
$add(file_exists(__DIR__ . '/vendor/autoload.php') ? 'ok' : 'bad', 'PHPMailer (vendor/) ' . (file_exists(__DIR__ . '/vendor/autoload.php') ? 'installed' : 'MISSING'),
    file_exists(__DIR__ . '/vendor/autoload.php') ? '' : 'Upload the backend/vendor folder.');
$add(version_compare(PHP_VERSION, '8.0', '>=') ? 'ok' : 'bad', 'PHP ' . PHP_VERSION, version_compare(PHP_VERSION, '8.0', '>=') ? '' : 'Select PHP 8.0 or newer in cPanel → MultiPHP Manager / Select PHP Version.');
$add(extension_loaded('pdo_mysql') ? 'ok' : 'bad', 'pdo_mysql extension ' . (extension_loaded('pdo_mysql') ? 'enabled' : 'MISSING'),
    extension_loaded('pdo_mysql') ? '' : 'Enable pdo_mysql in cPanel → Select PHP Version → Extensions.');

// ── Database ─────────────────────────────────────────────────────────────────
$using = sprintf('host <b>%s</b>, database <b>%s</b>, user <b>%s</b>, password %s',
    htmlspecialchars(DB_HOST), htmlspecialchars(DB_NAME), htmlspecialchars(DB_USER), DB_PASS === '' ? '<b>EMPTY</b>' : 'set (' . strlen(DB_PASS) . ' chars)');
try {
    $db = new PDO(sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_NAME), DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
    $add('ok', 'Database connection works', $using);

    $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $need   = ['properties', 'admins', 'admin_tokens', 'bookings', 'blocked_dates', 'price_overrides'];
    $miss   = array_diff($need, $tables);
    if (!$tables) {
        $add('bad', 'Database is empty', 'Import backend/schema.sql in phpMyAdmin (select this database → Import).');
    } elseif ($miss) {
        $old = in_array('bookings', $tables, true);
        $add('bad', 'Missing tables: ' . implode(', ', $miss),
            $old ? 'Your database needs upgrading: import backend/migrations/2026_11_26_add_properties.sql in phpMyAdmin, or open backend/setup.php (keeps existing bookings).'
                 : 'Import backend/schema.sql in phpMyAdmin.');
    } else {
        $add('ok', 'All tables present');
        $villas = (int) $db->query("SELECT COUNT(*) FROM properties WHERE listing_type = 'rent'")->fetchColumn();
        $admins = (int) $db->query('SELECT COUNT(*) FROM admins WHERE is_active = 1')->fetchColumn();
        $add($villas >= 1 ? 'ok' : 'bad', "$villas rental propert" . ($villas === 1 ? 'y' : 'ies') . " configured", $villas >= 1 ? '' : 'Add a rental in Dashboard → Properties, or re-import backend/schema.sql.');
        $add($admins > 0 ? 'ok' : 'bad', "$admins active admin account(s)", $admins > 0 ? '' : 'Open backend/setup.php to create one.');
        $st = $db->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'status'")->fetchColumn();
        if ($st && strpos($st, 'confirmed') === false) $add('bad', 'bookings table uses the old statuses', 'Open backend/setup.php to upgrade it.');
    }
} catch (PDOException $e) {
    $code = (int) ($e->errorInfo[1] ?? 0);
    $why = [
        1045 => 'Wrong username or password, or the user doesn\'t exist. In cPanel → MySQL Databases check the user exists (full name incl. prefix), use "Change Password" to set a known one, and put it in DB_PASS in backend/.env.',
        1044 => 'The user exists but has no access to this database. cPanel → MySQL Databases → "Add User To Database" → pick both → tick ALL PRIVILEGES.',
        1049 => 'This database name doesn\'t exist. Copy the exact name (incl. prefix, e.g. firstros_…) from cPanel → MySQL Databases into DB_NAME in backend/.env.',
        2002 => 'Can\'t reach the database server. On cPanel DB_HOST should be "localhost".',
    ][$code] ?? 'See the error message above.';
    $add('bad', 'Database connection FAILED' . ($code ? " (MySQL error $code)" : ''),
        $using . '<br><code>' . htmlspecialchars($e->getMessage()) . '</code><br><br><b>Fix:</b> ' . $why);
}

// ── Email ────────────────────────────────────────────────────────────────────
if (MAIL_DRIVER === 'smtp') {
    $add(SMTP_PASS !== '' ? 'ok' : 'warn', 'Email password ' . (SMTP_PASS !== '' ? 'set' : 'NOT set'),
        SMTP_PASS !== '' ? 'Sending as ' . htmlspecialchars(SMTP_USER) . ' via ' . htmlspecialchars(SMTP_HOST . ':' . SMTP_PORT) . '. Use Dashboard → Users → Send test email to confirm.'
                         : 'Add SMTP_PASSWORD to backend/.env, or booking emails won\'t be sent.');
} else {
    $add('warn', 'MAIL_DRIVER is "' . htmlspecialchars(MAIL_DRIVER) . '"', 'On the live site it should be "smtp".');
}

$colors = ['ok' => ['#065f46', '#d1fae5', '✓'], 'warn' => ['#92400e', '#fef3c7', '!'], 'bad' => ['#991b1b', '#fee2e2', '✗']];
$allOk  = !array_filter($checks, fn ($c) => $c[0] === 'bad');
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Firstrose deployment check</title>
<style>body{font-family:system-ui,sans-serif;background:#f7f5f2;margin:0;padding:24px 16px;color:#18181b}.w{max-width:760px;margin:auto}
.c{border-radius:10px;padding:12px 14px;margin:8px 0;font-size:14px;line-height:1.5}.c b{font-weight:600}code{font-size:12px;word-break:break-word}
.warn{background:#fffbeb;border:1px solid #f59e0b;border-radius:8px;padding:10px 14px;font-size:13px;color:#92400e}</style></head>
<body><div class="w">
<h1 style="font-size:22px;margin:0 0 4px">Firstrose deployment check</h1>
<p style="color:#52525b;margin:0 0 14px"><?= $allOk ? 'No blocking problems found.' : 'Fix the red items below, then reload this page.' ?></p>
<?php foreach ($checks as [$s, $t, $d]): [$fg, $bg, $ic] = $colors[$s]; ?>
  <div class="c" style="background:<?= $bg ?>;color:<?= $fg ?>"><b><?= $ic ?> <?= $t ?></b><?= $d ? '<br>' . $d : '' ?></div>
<?php endforeach; ?>
<p class="warn"><b>Delete <code>backend/db-check.php</code></b> from the server when you're done.</p>
</div></body></html>
