<?php
/**
 * Blocked periods (owner use, maintenance, Airbnb/Booking.com stays…).
 *
 *   GET    ?villa_id=&from=&to=        list (filters optional)
 *   POST   {villa_id, room_number?, check_in, check_out, source?, note?, force?}
 *          check_out is exclusive — the first night that is free again
 *   DELETE ?id=
 */
require_once __DIR__ . '/../../cors.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../lib/booking.php';

allow_methods('GET', 'POST', 'DELETE');
$me = require_admin();
$db = get_db();

function block_public(array $b): array {
    $b['id'] = (int) $b['id'];
    $b['room_number'] = nullable_int($b['room_number']);
    return $b;
}

if (method() === 'GET') {
    $where = []; $params = [];
    if (!empty($_GET['villa_id']))            { $where[] = 'villa_id = ?';  $params[] = $_GET['villa_id']; }
    if (is_valid_date($_GET['from'] ?? null)) { $where[] = 'check_out > ?'; $params[] = $_GET['from']; }
    if (is_valid_date($_GET['to'] ?? null))   { $where[] = 'check_in < ?';  $params[] = $_GET['to']; }
    $s = $db->prepare('SELECT * FROM blocked_dates' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY check_in ASC');
    $s->execute($params);
    json_out(array_map('block_public', $s->fetchAll()));
}

if (method() === 'POST') {
    $in    = body();
    $villa = require_villa($db, $in['villa_id'] ?? '');
    $room  = normalize_room($villa, $in['room_number'] ?? null);
    $ci    = require_date($in['check_in'] ?? null, 'check_in');
    $co    = require_date($in['check_out'] ?? null, 'check_out');
    if ($ci >= $co) json_error('check_out must be after check_in');

    if (empty($in['force'])) {
        // Warn if a confirmed booking already sits in this period
        foreach (occupancy($db, $villa, $ci, $co) as $d => $day) {
            foreach ($day['rooms'] as $no => $r) {
                if ($r['type'] === 'booking' && ($room === null || $room === $no)) {
                    json_error("Booking #{$r['id']} ({$r['label']}) already holds $d.", 409, ['conflict' => true]);
                }
            }
        }
    }

    $s = $db->prepare('INSERT INTO blocked_dates (villa_id, room_number, check_in, check_out, source, note, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $s->execute([
        $villa['id'], $room, $ci, $co,
        mb_substr(trim((string) ($in['source'] ?? 'Manual')), 0, 50) ?: 'Manual',
        mb_substr(trim((string) ($in['note'] ?? '')), 0, 255) ?: null,
        $me['id'],
    ]);
    $s = $db->prepare('SELECT * FROM blocked_dates WHERE id = ?');
    $s->execute([$db->lastInsertId()]);
    json_out(block_public($s->fetch()), 201);
}

// DELETE
$id = (int) ($_GET['id'] ?? 0);
if (!$id) json_error('Missing id');
$s = $db->prepare('DELETE FROM blocked_dates WHERE id = ?');
$s->execute([$id]);
if (!$s->rowCount()) json_error('Block not found', 404);
json_out(['success' => true]);
