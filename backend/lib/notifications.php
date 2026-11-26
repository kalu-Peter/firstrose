<?php
/**
 * Booking emails — guest and admin. Each function is fire-and-forget.
 *
 *   New request (website)   → admin alert  + guest "request received"
 *   Confirmed               → guest confirmation (+ admin copy)
 *   Cancelled               → guest notice
 */

require_once __DIR__ . '/mailer.php';

function e(?string $s): string {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function fmt_email_date(string $d): string {
    return date('D, j M Y', strtotime($d));
}

function booking_room_label(array $b): string {
    return $b['room_number'] ? "Room {$b['room_number']}" : 'Whole property';
}

function booking_nights(array $b): int {
    return (int) round((strtotime($b['check_out']) - strtotime($b['check_in'])) / 86400);
}

/** Key/value rows shown in every booking email. */
function booking_rows(array $b, bool $forAdmin = false): array {
    $n = booking_nights($b);
    $rows = [
        'Booking'   => '#' . $b['id'],
        'Villa'     => $b['villa_name'],
        'Room'      => booking_room_label($b),
        'Check-in'  => fmt_email_date($b['check_in']) . (CHECKIN_TIME ? ' (from ' . CHECKIN_TIME . ')' : ''),
        'Check-out' => fmt_email_date($b['check_out']) . (CHECKOUT_TIME ? ' (by ' . CHECKOUT_TIME . ')' : ''),
        'Nights'    => (string) $n,
        'Guests'    => (string) $b['guests'],
    ];
    if ($b['total_price'] !== null && $b['total_price'] !== '') {
        $rows['Total'] = CURRENCY . ' ' . number_format((float) $b['total_price']);
    }
    if ($forAdmin) {
        $rows = ['Guest' => $b['guest_name'], 'Email' => $b['email'], 'Phone' => $b['phone'] ?: '—'] + $rows;
        $rows['Source'] = $b['source'] ?? 'website';
        if (!empty($b['message'])) $rows['Message'] = $b['message'];
    }
    return $rows;
}

/**
 * Shared HTML layout (table-based + inline styles for email clients).
 * $accent: colour of the status pill.
 */
function email_layout(string $preheader, string $heading, string $pill, string $accent, string $introHtml, array $rows, ?array $button = null, string $outroHtml = ''): string {
    $rowsHtml = '';
    foreach ($rows as $k => $v) {
        $rowsHtml .= '<tr><td style="padding:8px 0;color:#71717a;font-size:14px;width:120px;vertical-align:top">' . e($k) . '</td>'
                   . '<td style="padding:8px 0;color:#18181b;font-size:14px;font-weight:500;white-space:pre-wrap">' . e($v) . '</td></tr>';
    }
    $btn = $button
        ? '<tr><td style="padding:8px 32px 8px"><a href="' . e($button[1]) . '" style="display:inline-block;background:#3f3f46;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:999px;font-size:14px;font-weight:600">' . e($button[0]) . '</a></td></tr>'
        : '';
    $site  = e(SITE_URL);
    $name  = e(SITE_NAME);
    $phone = e(CONTACT_PHONE);
    $from  = e(MAIL_FROM);
    $wa    = 'https://wa.me/' . preg_replace('/\D/', '', CONTACT_PHONE);

    return <<<HTML
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{$name}</title></head>
<body style="margin:0;padding:0;background:#f4f1ec;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif">
<span style="display:none;max-height:0;overflow:hidden;opacity:0">{$preheader}</span>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f1ec;padding:24px 12px">
<tr><td align="center">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e7e2da">
    <tr><td style="background:#18181b;padding:22px 32px">
      <span style="font-family:Georgia,serif;font-size:22px;color:#ffffff">First<span style="color:#d4d4d8">rose</span></span>
      <span style="float:right;color:#a1a1aa;font-size:12px;line-height:30px">Galu Beach · Diani</span>
    </td></tr>
    <tr><td style="padding:28px 32px 4px">
      <span style="display:inline-block;background:{$accent};color:#ffffff;font-size:12px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;padding:4px 10px;border-radius:999px">{$pill}</span>
      <h1 style="margin:14px 0 8px;font-family:Georgia,serif;font-weight:400;font-size:26px;color:#18181b">{$heading}</h1>
      <div style="color:#3f3f46;font-size:15px;line-height:1.6">{$introHtml}</div>
    </td></tr>
    <tr><td style="padding:12px 32px 16px">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #eee;border-bottom:1px solid #eee">{$rowsHtml}</table>
    </td></tr>
    {$btn}
    <tr><td style="padding:8px 32px 28px;color:#3f3f46;font-size:14px;line-height:1.6">{$outroHtml}</td></tr>
    <tr><td style="background:#faf8f5;padding:18px 32px;color:#71717a;font-size:12px;line-height:1.6;border-top:1px solid #eee">
      {$name} · Galu Beach, Diani, Kenya<br>
      <a href="{$wa}" style="color:#52525b">WhatsApp {$phone}</a> · <a href="mailto:{$from}" style="color:#52525b">{$from}</a> · <a href="{$site}" style="color:#52525b">{$site}</a>
    </td></tr>
  </table>
</td></tr></table>
</body></html>
HTML;
}

function email_text(string $heading, string $intro, array $rows, string $outro = ''): string {
    $lines = [$heading, '', $intro, ''];
    foreach ($rows as $k => $v) $lines[] = str_pad($k . ':', 11) . ' ' . $v;
    if ($outro) { $lines[] = ''; $lines[] = $outro; }
    $lines[] = '';
    $lines[] = '— ' . SITE_NAME . ' · WhatsApp ' . CONTACT_PHONE . ' · ' . MAIL_FROM . ' · ' . SITE_URL;
    return implode("\n", $lines);
}

// ── Notifications ─────────────────────────────────────────────────────────────

/** Website request: alert the admin + acknowledge to the guest (pending). */
function notify_booking_received(array $b): void {
    $first = e(explode(' ', trim($b['guest_name']))[0]);

    // Admin
    $rows = booking_rows($b, true);
    send_email(
        admin_recipients(),
        "New booking request #{$b['id']} — {$b['guest_name']}, " . date('j M', strtotime($b['check_in'])),
        email_layout(
            "New request from {$b['guest_name']}", 'New booking request', 'Pending', '#d97706',
            '<p style="margin:0">A guest has requested a stay. Review and confirm or cancel it in the dashboard. Reply to this email to contact the guest directly.</p>',
            $rows, ['Open in dashboard', SITE_URL . '/admin?tab=reservations']
        ),
        email_text('New booking request', 'Review it in the dashboard: ' . SITE_URL . '/admin?tab=reservations', $rows),
        $b['email']
    );

    // Guest
    $rows = booking_rows($b);
    $outro = 'We\'ll confirm availability and get back to you within 24 hours. Your dates are <b>not reserved until we confirm</b>. Questions? Just reply to this email or message us on WhatsApp.';
    send_email(
        $b['email'],
        "We've received your booking request — " . SITE_NAME,
        email_layout(
            'Thanks — we\'ve received your request', "Thank you, {$first}!", 'Request received', '#d97706',
            '<p style="margin:0">We\'ve received your booking request for <b>' . e($b['villa_name']) . '</b>. Here\'s a summary:</p>',
            $rows, null, $outro
        ),
        email_text("Thank you, {$b['guest_name']}!", "We've received your booking request for {$b['villa_name']}.", $rows, strip_tags($outro)),
        MAIL_FROM
    );
}

/** Booking confirmed: guest confirmation + copy to admin. */
function notify_booking_confirmed(array $b, bool $copyAdmin = true): void {
    $first = e(explode(' ', trim($b['guest_name']))[0]);
    $rows  = booking_rows($b);
    $outro = '<b>Getting there:</b> Firstrose is at Galu Beach, Diani, about a 10-minute walk from the ocean. '
           . 'We\'ll share directions and check-in details before you arrive.<br><br>'
           . 'Need to change something? Reply to this email or message us on WhatsApp. We look forward to hosting you!';
    send_email(
        $b['email'],
        "Your booking is confirmed — " . SITE_NAME . " #{$b['id']}",
        email_layout(
            'Your stay is confirmed', "You're all set, {$first}!", 'Confirmed', '#059669',
            '<p style="margin:0">Great news: your booking at <b>' . e($b['villa_name']) . '</b> is <b>confirmed</b>.</p>',
            $rows, null, $outro
        ),
        email_text("You're all set, {$b['guest_name']}!", "Your booking at {$b['villa_name']} is confirmed.", $rows, strip_tags(str_replace('<br>', "\n", $outro))),
        MAIL_FROM
    );

    if ($copyAdmin) {
        $rows = booking_rows($b, true);
        send_email(
            admin_recipients(),
            "Confirmed: booking #{$b['id']} — {$b['guest_name']}",
            email_layout("Booking #{$b['id']} confirmed", 'Booking confirmed', 'Confirmed', '#059669',
                '<p style="margin:0">This booking is confirmed and the guest has been emailed.</p>',
                $rows, ['Open in dashboard', SITE_URL . '/admin?tab=reservations']),
            email_text('Booking confirmed', 'The guest has been emailed.', $rows),
            $b['email']
        );
    }
}

/** Booking cancelled: notify the guest. */
function notify_booking_cancelled(array $b): void {
    $first = e(explode(' ', trim($b['guest_name']))[0]);
    $rows  = booking_rows($b);
    $outro = 'If this is unexpected, or you\'d like to look at other dates, just reply to this email or message us on WhatsApp. We\'d love to host you another time.';
    send_email(
        $b['email'],
        "Booking update — " . SITE_NAME . " #{$b['id']}",
        email_layout(
            'Your booking has been cancelled', "Hi {$first},", 'Cancelled', '#71717a',
            '<p style="margin:0">Your booking at <b>' . e($b['villa_name']) . '</b> has been <b>cancelled</b>.</p>',
            $rows, ['See other dates', SITE_URL . '/contact'], $outro
        ),
        email_text("Hi {$b['guest_name']},", "Your booking at {$b['villa_name']} has been cancelled.", $rows, $outro),
        MAIL_FROM
    );
}
