<?php
/**
 * Outgoing email. Driver chosen by MAIL_DRIVER (see config.php).
 * Sending never throws: a failed email must not break a booking. Failures are
 * written to the PHP error log and to storage/mail/errors.log.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

const MAIL_STORAGE = __DIR__ . '/../storage/mail';

/**
 * @param string|string[] $to
 * @return array{ok: bool, error?: string, file?: string}
 */
function send_email($to, string $subject, string $html, string $text, ?string $replyTo = null): array {
    $to = array_values(array_filter(array_map('trim', is_array($to) ? $to : explode(',', $to))));
    if (!$to || MAIL_DRIVER === 'off') return ['ok' => false, 'error' => 'Email disabled or no recipient'];

    if (MAIL_DRIVER === 'log') return mail_to_file($to, $subject, $html, $replyTo);

    $m = new PHPMailer(true);
    try {
        $m->CharSet = PHPMailer::CHARSET_UTF8;
        if (MAIL_DRIVER === 'smtp') {
            if (SMTP_PASS === '') throw new MailException('SMTP_PASS is not set in config.local.php');
            $m->isSMTP();
            $m->Host       = SMTP_HOST;
            $m->Port       = (int) SMTP_PORT;
            $m->SMTPAuth   = true;
            $m->Username   = SMTP_USER;
            $m->Password   = SMTP_PASS;
            $m->SMTPSecure = SMTP_SECURE === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
            $m->Timeout    = 15;
            if (!SMTP_VERIFY_PEER) {
                $m->SMTPOptions = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]];
            }
        } else {
            $m->isMail();
        }
        $m->setFrom(MAIL_FROM, MAIL_FROM_NAME);
        foreach ($to as $addr) $m->addAddress($addr);
        if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $m->addReplyTo($replyTo);
        $m->Subject = $subject;
        $m->isHTML(true);
        $m->Body    = $html;
        $m->AltBody = $text;
        $m->send();
        return ['ok' => true];
    } catch (MailException $e) {
        $err = $m->ErrorInfo ?: $e->getMessage();
        mail_log_error(implode(', ', $to), $subject, $err);
        return ['ok' => false, 'error' => $err];
    }
}

/** Local dev: save the email as an HTML file you can open in a browser. */
function mail_to_file(array $to, string $subject, string $html, ?string $replyTo): array {
    if (!is_dir(MAIL_STORAGE)) @mkdir(MAIL_STORAGE, 0775, true);
    $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($subject));
    $file = MAIL_STORAGE . '/' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(2)), 0, 4) . '-' . trim(substr($slug, 0, 50), '-') . '.html';
    $meta = '<!-- To: ' . htmlspecialchars(implode(', ', $to)) . ' | From: ' . MAIL_FROM
          . ($replyTo ? ' | Reply-To: ' . htmlspecialchars($replyTo) : '')
          . ' | Subject: ' . htmlspecialchars($subject) . " -->\n";
    $banner = '<div style="font:13px monospace;background:#fef3c7;padding:10px 16px;border-bottom:1px solid #f59e0b">'
            . '<b>To:</b> ' . htmlspecialchars(implode(', ', $to)) . ' &nbsp; <b>Subject:</b> ' . htmlspecialchars($subject)
            . ($replyTo ? ' &nbsp; <b>Reply-To:</b> ' . htmlspecialchars($replyTo) : '') . '</div>';
    file_put_contents($file, $meta . preg_replace('/(<body[^>]*>)/', '$1' . $banner, $html, 1));
    return ['ok' => true, 'file' => basename($file)];
}

function mail_log_error(string $to, string $subject, string $err): void {
    error_log("Mail to $to failed ($subject): $err");
    if (!is_dir(MAIL_STORAGE)) @mkdir(MAIL_STORAGE, 0775, true);
    @file_put_contents(MAIL_STORAGE . '/errors.log', date('c') . " | $to | $subject | $err\n", FILE_APPEND);
}

function admin_recipients(): array {
    return array_values(array_filter(array_map('trim', explode(',', ADMIN_NOTIFY_EMAILS))));
}
