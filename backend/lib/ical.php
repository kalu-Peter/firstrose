<?php
/**
 * iCal (.ics) calendar sync.
 *
 * IMPORT  calendar_feeds → fetch each URL, store its reservations in
 *         calendar_feed_events. occupancy() treats them as blocked nights.
 * EXPORT  /api/ical.php?t=<token> → our direct bookings + manual blocks
 *         (+ reservations imported from other listings/platforms) as an .ics feed.
 *
 * A failed fetch never wipes previously imported events (a temporary Airbnb
 * outage must not suddenly open dates for double booking).
 */

require_once __DIR__ . '/booking.php';
require_once __DIR__ . '/notifications.php';

const ICAL_MAX_BYTES   = 5 * 1024 * 1024;
const ICAL_EXPORT_DAYS = 540;   // how far ahead the export covers

// ── Parsing ───────────────────────────────────────────────────────────────────

/** iCal date/datetime → Y-m-d (dates only; Airbnb uses VALUE=DATE). */
function ical_date(string $v): ?string {
    if (!preg_match('/^(\d{4})(\d{2})(\d{2})/', trim($v), $m)) return null;
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "$m[1]-$m[2]-$m[3]" : null;
}

function ical_unescape(string $s): string {
    return str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], $s);
}

/**
 * Parse VEVENTs. Returns [['uid','check_in','check_out','summary'], …]
 * Skips cancelled and malformed events.
 */
function parse_ical(string $ics): array {
    if (strpos($ics, 'BEGIN:VCALENDAR') === false) throw new RuntimeException("That link didn't return a calendar (.ics) file");
    // Unfold continuation lines (RFC 5545: CRLF followed by space/tab)
    $ics   = preg_replace("/\r?\n[ \t]/", '', str_replace("\r\n", "\n", $ics));
    $out   = [];
    $event = null;
    foreach (explode("\n", $ics) as $line) {
        if ($line === 'BEGIN:VEVENT') { $event = []; continue; }
        if ($line === 'END:VEVENT') {
            if ($event !== null) {
                $ci = $event['DTSTART'] ?? null;
                $co = $event['DTEND'] ?? ($ci ? date('Y-m-d', strtotime("$ci +1 day")) : null);
                $cancelled = strtoupper($event['STATUS'] ?? '') === 'CANCELLED';
                if ($ci && $co && $co > $ci && !$cancelled) {
                    $out[] = [
                        'uid'       => mb_substr($event['UID'] ?? md5("$ci|$co|" . ($event['SUMMARY'] ?? '')), 0, 255),
                        'check_in'  => $ci,
                        'check_out' => $co,
                        'summary'   => mb_substr(ical_unescape($event['SUMMARY'] ?? ''), 0, 255) ?: null,
                    ];
                }
            }
            $event = null;
            continue;
        }
        if ($event === null || !preg_match('/^([A-Z-]+)(;[^:]*)?:(.*)$/', $line, $m)) continue;
        [$name, $value] = [$m[1], $m[3]];
        if ($name === 'DTSTART' || $name === 'DTEND') $event[$name] = ical_date($value);
        elseif (in_array($name, ['UID', 'SUMMARY', 'STATUS'], true)) $event[$name] = $value;
    }
    return $out;
}

// ── Fetching ──────────────────────────────────────────────────────────────────

function validate_feed_url(string $url): string {
    $url = trim($url);
    if (str_starts_with($url, 'webcal://')) $url = 'https://' . substr($url, 9);
    if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url)) {
        json_error('Enter the full calendar link, starting with https://');
    }
    return $url;
}

function fetch_ical(string $url): string {
    $ch = curl_init($url);
    $body = '';
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; CalendarSync/1.0)',
        CURLOPT_HTTPHEADER     => ['Accept: text/calendar, */*'],
        CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$body) {
            $body .= $chunk;
            return strlen($body) > ICAL_MAX_BYTES ? 0 : strlen($chunk);   // abort oversized responses
        },
    ]);
    $ok   = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err  = curl_error($ch);
    if (!$ok && strlen($body) > ICAL_MAX_BYTES) throw new RuntimeException('Calendar file is too large');
    if (!$ok) throw new RuntimeException('Could not download the calendar: ' . ($err ?: 'connection failed'));
    if ($code === 404 || $code === 410) throw new RuntimeException("Calendar link not found (HTTP $code). Copy a fresh link from Airbnb.");
    if ($code >= 400) throw new RuntimeException("Calendar server returned HTTP $code");
    return $body;
}

// ── Sync ──────────────────────────────────────────────────────────────────────

function feed_public(array $f): array {
    return [
        'id'               => (int) $f['id'],
        'villa_id'         => $f['villa_id'],
        'room_number'      => $f['room_number'] !== null ? (int) $f['room_number'] : null,
        'source'           => $f['source'],
        'url'              => $f['url'],
        'is_active'        => (bool) $f['is_active'],
        'last_synced_at'   => $f['last_synced_at'],
        'last_status'      => $f['last_status'],
        'last_error'       => $f['last_error'],
        'last_event_count' => (int) $f['last_event_count'],
    ];
}

/**
 * Sync one feed. Returns ['ok', 'events', 'added', 'removed', 'conflicts' => [...], 'error'?]
 * $notify: email admins about NEW reservations that overlap confirmed direct bookings.
 */
function sync_feed(PDO $db, array $feed, bool $notify = true): array {
    $villa = get_villa($db, $feed['villa_id']);
    $mark  = $db->prepare('UPDATE calendar_feeds SET last_synced_at = NOW(), last_status = ?, last_error = ?, last_event_count = ? WHERE id = ?');
    try {
        if (!$villa) throw new RuntimeException('The property for this calendar no longer exists');
        $events = parse_ical(fetch_ical($feed['url']));
    } catch (Throwable $e) {
        $mark->execute(['error', mb_substr($e->getMessage(), 0, 500), (int) $feed['last_event_count'], $feed['id']]);
        return ['ok' => false, 'error' => $e->getMessage(), 'events' => (int) $feed['last_event_count'], 'added' => 0, 'removed' => 0, 'conflicts' => []];
    }

    // Keep only stays that haven't ended yet
    $today  = date('Y-m-d');
    $events = array_values(array_filter($events, fn ($e) => $e['check_out'] >= $today));

    $s = $db->prepare('SELECT uid, check_in FROM calendar_feed_events WHERE feed_id = ?');
    $s->execute([$feed['id']]);
    $before = array_flip(array_map(fn ($r) => $r['uid'] . '|' . $r['check_in'], $s->fetchAll()));
    $after  = array_flip(array_map(fn ($e) => $e['uid'] . '|' . $e['check_in'], $events));
    $new    = array_filter($events, fn ($e) => !isset($before[$e['uid'] . '|' . $e['check_in']]));

    $db->beginTransaction();
    $db->prepare('DELETE FROM calendar_feed_events WHERE feed_id = ?')->execute([$feed['id']]);
    $ins = $db->prepare('INSERT IGNORE INTO calendar_feed_events (feed_id, uid, check_in, check_out, summary) VALUES (?, ?, ?, ?, ?)');
    foreach ($events as $e) $ins->execute([$feed['id'], $e['uid'], $e['check_in'], $e['check_out'], $e['summary']]);
    $mark->execute(['ok', null, count($events), $feed['id']]);
    $db->commit();

    // Double-booking check: imported stays vs confirmed direct bookings
    $conflicts = [];
    foreach ($events as $i => $e) {   // $new keeps $events' keys (array_filter)
        foreach (direct_booking_overlaps($db, $villa, nullable_int($feed['room_number']), $e['check_in'], $e['check_out']) as $b) {
            $conflicts[] = ['booking_id' => (int) $b['id'], 'guest_name' => $b['guest_name'], 'check_in' => $e['check_in'], 'check_out' => $e['check_out'],
                            'is_new' => isset($new[$i])];
        }
    }
    $fresh = array_values(array_filter($conflicts, fn ($c) => $c['is_new']));
    if ($notify && $fresh) notify_sync_conflicts($villa, $feed, $fresh);

    return [
        'ok' => true, 'events' => count($events), 'added' => count($new),
        'removed' => count(array_diff_key($before, $after)), 'conflicts' => $conflicts,
    ];
}

/** Confirmed (or deposit-paid) direct bookings that share a room and night with [ci, co). */
function direct_booking_overlaps(PDO $db, array $villa, ?int $room, string $ci, string $co): array {
    $s = $db->prepare(
        "SELECT id, guest_name, room_number FROM bookings
          WHERE villa_id = ? AND status <> 'cancelled' AND (status = 'confirmed' OR deposit_paid = 1)
            AND check_in < ? AND check_out > ?"
    );
    $s->execute([$villa['id'], $co, $ci]);
    $mine = rooms_of($villa, $room);
    return array_values(array_filter($s->fetchAll(), fn ($b) => array_intersect($mine, rooms_of($villa, normalize_room_silent($villa, $b['room_number'])))));
}

/** Sync every active feed (cron). Returns per-feed results keyed by feed id. */
function sync_all_feeds(PDO $db, bool $notify = true): array {
    $out = [];
    foreach ($db->query('SELECT * FROM calendar_feeds WHERE is_active = 1 ORDER BY id')->fetchAll() as $f) {
        $out[(int) $f['id']] = sync_feed($db, $f, $notify) + ['villa_id' => $f['villa_id'], 'source' => $f['source']];
    }
    return $out;
}

function notify_sync_conflicts(array $villa, array $feed, array $conflicts): void {
    $room = $feed['room_number'] ? "Room {$feed['room_number']}" : 'Whole property';
    $rows = ['Property' => $villa['name'], 'Calendar' => "{$feed['source']} · $room"];
    foreach ($conflicts as $i => $c) {
        $rows['Overlap ' . ($i + 1)] = date('j M', strtotime($c['check_in'])) . ' → ' . date('j M Y', strtotime($c['check_out']))
            . " · direct booking #{$c['booking_id']} ({$c['guest_name']})";
    }
    send_email(
        admin_recipients(),
        "⚠ Possible double booking — {$villa['name']}",
        email_layout('Possible double booking', 'Possible double booking', 'Action needed', '#dc2626',
            '<p style="margin:0">A new reservation from <b>' . e($feed['source']) . '</b> overlaps a confirmed direct booking. Check both calendars and contact the guest(s) as needed.</p>',
            $rows, ['Open availability', SITE_URL . '/admin?tab=availability']),
        email_text('Possible double booking', "A new {$feed['source']} reservation overlaps a confirmed direct booking.", $rows)
    );
}

// ── Export ────────────────────────────────────────────────────────────────────

/** Public base URL of the backend, e.g. https://firstrose.co.ke/backend */
function backend_base_url(): string {
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $base   = preg_replace('#/api/.*$#', '', $script);
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $base;
}

function export_url(string $token): string {
    return backend_base_url() . '/api/ical.php?t=' . $token;
}

/** Get (or create) the export link for one property/room + target platform. */
function export_token(PDO $db, string $villaId, int $room, string $platform): string {
    $s = $db->prepare('SELECT token FROM calendar_exports WHERE villa_id = ? AND room_number = ? AND platform = ?');
    $s->execute([$villaId, $room, $platform]);
    if ($t = $s->fetchColumn()) return $t;
    $t = bin2hex(random_bytes(20));
    $db->prepare('INSERT INTO calendar_exports (villa_id, room_number, platform, token) VALUES (?, ?, ?, ?)')->execute([$villaId, $room, $platform, $t]);
    return $t;
}

/**
 * Build the .ics for an export target. A night is "not available" when the
 * target room (or, for the whole property, ANY room) is taken by a direct
 * booking, a manual block, or a reservation imported from another platform.
 */
function build_export_ics(PDO $db, array $villa, int $room, string $platform): string {
    $from = date('Y-m-d', strtotime('-7 days'));
    $to   = date('Y-m-d', strtotime('+' . ICAL_EXPORT_DAYS . ' days'));
    $target = $room ? [$room] : range(1, max(1, $villa['room_count']));

    $nights = [];
    $mark = function (?int $r, string $ci, string $co) use (&$nights, $villa, $target, $from, $to) {
        if (!array_intersect($target, rooms_of($villa, $r))) return;
        foreach (date_range(max($from, $ci), min($to, $co)) as $d) $nights[$d] = true;
    };

    $s = $db->prepare("SELECT room_number, check_in, check_out FROM bookings WHERE villa_id = ? AND status <> 'cancelled' AND (status = 'confirmed' OR deposit_paid = 1) AND check_in < ? AND check_out > ?");
    $s->execute([$villa['id'], $to, $from]);
    foreach ($s->fetchAll() as $b) $mark(normalize_room_silent($villa, $b['room_number']), $b['check_in'], $b['check_out']);

    $s = $db->prepare('SELECT room_number, check_in, check_out FROM blocked_dates WHERE villa_id = ? AND check_in < ? AND check_out > ?');
    $s->execute([$villa['id'], $to, $from]);
    foreach ($s->fetchAll() as $b) $mark(normalize_room_silent($villa, $b['room_number']), $b['check_in'], $b['check_out']);

    // Imported reservations — except those that came from the very listing reading
    // this export (same platform + same room). Another Airbnb listing's stays ARE
    // included: e.g. Room 2 booked on Airbnb must also block the "whole floor" listing.
    $s = $db->prepare('SELECT f.room_number, e.check_in, e.check_out FROM calendar_feed_events e JOIN calendar_feeds f ON f.id = e.feed_id
                        WHERE f.villa_id = ? AND f.is_active = 1 AND NOT (f.source = ? AND f.room_number <=> ?)
                          AND e.check_in < ? AND e.check_out > ?');
    $s->execute([$villa['id'], $platform, $room ?: null, $to, $from]);
    foreach ($s->fetchAll() as $b) $mark(normalize_room_silent($villa, $b['room_number']), $b['check_in'], $b['check_out']);

    // Merge consecutive nights into ranges
    ksort($nights);
    $ranges = [];
    foreach (array_keys($nights) as $d) {
        $last = count($ranges) - 1;
        if ($last >= 0 && $ranges[$last][1] === $d) $ranges[$last][1] = date('Y-m-d', strtotime("$d +1 day"));
        else $ranges[] = [$d, date('Y-m-d', strtotime("$d +1 day"))];
    }

    $host  = parse_url(SITE_URL, PHP_URL_HOST) ?: 'firstrose.co.ke';
    $stamp = gmdate('Ymd\THis\Z');
    $name  = $villa['name'] . ($room ? " — Room $room" : '');
    $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//' . SITE_NAME . '//Booking calendar//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
              'X-WR-CALNAME:' . ical_escape($name)];
    foreach ($ranges as [$ci, $co]) {
        $lines[] = 'BEGIN:VEVENT';
        $lines[] = 'UID:' . md5("{$villa['id']}|$room|$ci") . "@$host";
        $lines[] = "DTSTAMP:$stamp";
        $lines[] = 'DTSTART;VALUE=DATE:' . str_replace('-', '', $ci);
        $lines[] = 'DTEND;VALUE=DATE:' . str_replace('-', '', $co);
        $lines[] = 'SUMMARY:' . ical_escape(SITE_NAME . ' - Not available');
        $lines[] = 'END:VEVENT';
    }
    $lines[] = 'END:VCALENDAR';
    return implode("\r\n", $lines) . "\r\n";
}

function ical_escape(string $s): string {
    return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $s);
}
