<?php
/**
 * Availability calendar for one villa/month.
 *   GET ?villa_id=&month=YYYY-MM
 *
 * Each day: status = available | partial | booked | blocked, plus which rooms
 * are held by which booking/block, and any pending requests for that night.
 */
require_once __DIR__ . '/../../cors.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../lib/booking.php';

allow_methods('GET');
require_admin();

$db    = get_db();
$villa = require_villa($db, $_GET['villa_id'] ?? '');
[$from, $to] = month_range($_GET['month'] ?? null);

$days = [];
foreach (occupancy($db, $villa, $from, $to) as $d => $day) {
    $rooms = [];
    foreach ($day['rooms'] as $no => $r) $rooms[] = ['room' => $no] + $r;
    $days[] = [
        'date'       => $d,
        'status'     => day_status($villa, $day),
        'rooms'      => $rooms,
        'free_rooms' => array_values(array_diff(range(1, max(1, $villa['room_count'])), array_keys($day['rooms']))),
        'pending'    => $day['pending'],
    ];
}

// Everything touching this month, for the side lists
$s = $db->prepare("SELECT * FROM bookings WHERE villa_id = ? AND status <> 'cancelled' AND check_in < ? AND check_out > ? ORDER BY check_in");
$s->execute([$villa['id'], $to, $from]);
$bookings = array_map('booking_public', $s->fetchAll());

$s = $db->prepare('SELECT * FROM blocked_dates WHERE villa_id = ? AND check_in < ? AND check_out > ? ORDER BY check_in');
$s->execute([$villa['id'], $to, $from]);
$blocks = $s->fetchAll();
foreach ($blocks as &$b) { $b['id'] = (int) $b['id']; $b['room_number'] = nullable_int($b['room_number']); }

json_out(['villa' => $villa, 'days' => $days, 'bookings' => $bookings, 'blocks' => $blocks]);
