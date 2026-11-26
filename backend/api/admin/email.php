<?php
/**
 * Email settings check (admin only).
 *   GET              → current mail configuration (no secrets)
 *   POST {to?}       → send a test email (defaults to your own email, else the admin inbox)
 */
require_once __DIR__ . '/../../cors.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../lib/notifications.php';

allow_methods('GET', 'POST');
$me = require_admin('admin');

$info = [
    'driver'           => MAIL_DRIVER,
    'from'             => MAIL_FROM,
    'admin_recipients' => admin_recipients(),
    'smtp_host'        => MAIL_DRIVER === 'smtp' ? SMTP_HOST . ':' . SMTP_PORT : null,
    'smtp_ready'       => MAIL_DRIVER !== 'smtp' || SMTP_PASS !== '',
];
if (method() === 'GET') json_out($info);

$to = trim((string) (body()['to'] ?? '')) ?: ($me['email'] ?: (admin_recipients()[0] ?? ''));
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) json_error('Enter a valid email address to send the test to');

$rows = ['Sent by' => ($me['name'] ?: $me['username']), 'Driver' => MAIL_DRIVER, 'From' => MAIL_FROM, 'Time' => date('D, j M Y H:i')];
$res  = send_email(
    $to,
    'Test email — ' . SITE_NAME . ' booking system',
    email_layout('Email is working', 'Email is working', 'Test', '#2563eb',
        '<p style="margin:0">If you can read this, booking notifications from <b>' . e(MAIL_FROM) . '</b> are being delivered.</p>', $rows),
    email_text('Email is working', 'Booking notifications are being delivered.', $rows)
);

if (!$res['ok']) json_error('Sending failed: ' . ($res['error'] ?? 'unknown error'), 502);
json_out(['success' => true, 'to' => $to] + $info + (isset($res['file']) ? ['saved_as' => $res['file']] : []));
