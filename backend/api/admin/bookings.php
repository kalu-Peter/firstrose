<?php
/**
 * Reservations CRUD.
 *
 *   GET    ?status=pending|confirmed|cancelled&villa_id=&q=&from=&to=   list
 *   GET    ?id=                                                         one booking
 *   POST   {...booking, status?, source?, total_price?, deposit_paid?, notify_guest?, force?}  manual booking
 *   PUT    ?id=  {fields to change, force?}                             edit
 *   DELETE ?id=                                                         delete permanently
 *
 * Status changes (confirm / cancel / deposit) go through update-booking.php.
 */
require_once __DIR__ . '/../../cors.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../lib/booking.php';
require_once __DIR__ . '/../../lib/notifications.php';

allow_methods('GET', 'POST', 'PUT', 'DELETE');
$me = require_admin();
$db = get_db();

const STATUSES = ['pending', 'confirmed', 'cancelled'];

// ── GET ──────────────────────────────────────────────────────────────────────
if (method() === 'GET') {
    if (isset($_GET['id'])) {
        $b = find_booking($db, (int) $_GET['id']);
        if (!$b) json_error('Booking not found', 404);
        json_out(booking_public($b));
    }

    $where = []; $params = [];
    if (in_array($_GET['status'] ?? '', STATUSES, true)) { $where[] = 'status = ?';   $params[] = $_GET['status']; }
    if (!empty($_GET['villa_id']))                       { $where[] = 'villa_id = ?'; $params[] = $_GET['villa_id']; }
    if (is_valid_date($_GET['from'] ?? null))            { $where[] = 'check_out > ?'; $params[] = $_GET['from']; }
    if (is_valid_date($_GET['to'] ?? null))              { $where[] = 'check_in < ?';  $params[] = $_GET['to']; }
    if (!empty($_GET['q'])) {
        $q = '%' . trim($_GET['q']) . '%';
        $where[] = '(guest_name LIKE ? OR email LIKE ? OR phone LIKE ? OR CAST(id AS CHAR) = ?)';
        array_push($params, $q, $q, $q, ltrim(trim($_GET['q']), '#'));
    }
    $sql = 'SELECT * FROM bookings' . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
         . " ORDER BY FIELD(status, 'pending', 'confirmed', 'cancelled'), check_in ASC, id DESC LIMIT 500";
    $s = $db->prepare($sql);
    $s->execute($params);
    json_out(array_map('booking_public', $s->fetchAll()));
}

$in = body();

/** Shared conflict check for confirmed bookings. */
function assert_no_conflict(PDO $db, array $villa, ?int $room, string $ci, string $co, ?int $exclude, array $in): void {
    if (!empty($in['force'])) return;
    if (!is_bookable($db, $villa, $room, $ci, $co, $exclude)) {
        json_error('These dates overlap another confirmed booking or a blocked period.', 409, ['conflict' => true]);
    }
}

// ── POST: manual booking ─────────────────────────────────────────────────────
if (method() === 'POST') {
    [$data, $villa] = validate_booking_input($db, $in);
    $status = in_array($in['status'] ?? '', STATUSES, true) ? $in['status'] : 'confirmed';
    if ($status === 'confirmed') {
        assert_no_conflict($db, $villa, $data['room_number'], $data['check_in'], $data['check_out'], null, $in);
    }
    $total = isset($in['total_price']) && $in['total_price'] !== ''
        ? (float) $in['total_price']
        : quote($db, $villa, $data['room_number'], $data['check_in'], $data['check_out'])['total_price'];

    $s = $db->prepare(
        'INSERT INTO bookings (villa_id, villa_name, guest_name, email, phone, check_in, check_out, guests, total_price,
                               message, admin_notes, room_number, status, deposit_paid, source, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $s->execute([
        $data['villa_id'], $data['villa_name'], $data['guest_name'], $data['email'], $data['phone'] ?? null,
        $data['check_in'], $data['check_out'], $data['guests'], $total, $data['message'] ?? null,
        trim((string) ($in['admin_notes'] ?? '')) ?: null, $data['room_number'], $status,
        !empty($in['deposit_paid']) ? 1 : 0, mb_substr(trim((string) ($in['source'] ?? 'manual')), 0, 30) ?: 'manual',
        $me['id'],
    ]);
    $created = find_booking($db, (int) $db->lastInsertId());
    $send    = $status === 'confirmed' && !empty($in['notify_guest']) && MAIL_DRIVER !== 'off';
    json_out_then(
        booking_public($created) + ['guest_emailed' => $send],
        201,
        fn () => $send && notify_booking_confirmed($created, false)
    );
}

// ── PUT / DELETE need an id ──────────────────────────────────────────────────
$id      = (int) ($_GET['id'] ?? $in['id'] ?? 0);
$booking = $id ? find_booking($db, $id) : null;
if (!$booking) json_error('Booking not found', 404);

if (method() === 'DELETE') {
    $db->prepare('DELETE FROM bookings WHERE id = ?')->execute([$id]);
    json_out(['success' => true]);
}

// PUT
[$data, $villa] = validate_booking_input($db, $in, true, $booking);
if (array_key_exists('admin_notes', $in)) $data['admin_notes'] = trim((string) $in['admin_notes']) ?: null;
if (array_key_exists('source', $in))      $data['source']      = mb_substr(trim((string) $in['source']), 0, 30) ?: 'manual';
if (array_key_exists('total_price', $in)) $data['total_price'] = $in['total_price'] === '' || $in['total_price'] === null ? null : (float) $in['total_price'];

$merged = array_merge($booking, $data);
$datesChanged = isset($data['check_in']) || array_key_exists('room_number', $data) || isset($data['villa_id']);
if ($booking['status'] === 'confirmed' && $datesChanged) {
    assert_no_conflict($db, $villa, nullable_int($merged['room_number']), $merged['check_in'], $merged['check_out'], $id, $in);
}
// Re-quote automatically when the stay changed and no explicit price was given
if ($datesChanged && !array_key_exists('total_price', $in)) {
    $data['total_price'] = quote($db, $villa, nullable_int($merged['room_number']), $merged['check_in'], $merged['check_out'])['total_price'];
}
if (!$data) json_error('Nothing to update');

$sets = implode(', ', array_map(fn ($k) => "`$k` = ?", array_keys($data)));
$db->prepare("UPDATE bookings SET $sets WHERE id = ?")->execute([...array_values($data), $id]);
json_out(booking_public(find_booking($db, $id)));
