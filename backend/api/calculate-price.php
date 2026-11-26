<?php
/** Public: price quote for a stay. ?villa_id&check_in&check_out[&room_number] */
require_once __DIR__ . '/../cors.php';
require_once __DIR__ . '/../lib/booking.php';

allow_methods('GET');

$db    = get_db();
$villa = require_villa($db, $_GET['villa_id'] ?? '');
$ci    = require_date($_GET['check_in'] ?? null, 'check_in');
$co    = require_date($_GET['check_out'] ?? null, 'check_out');
if ($ci >= $co) json_error('check_out must be after check_in');
if (count(date_range($ci, $co)) > 366) json_error('Range too long');

// Per-room villas quote ONE room by default (matches the "per room / day" label)
$room = $villa['room_count'] > 1 ? (normalize_room($villa, $_GET['room_number'] ?? null) ?? 1) : null;
if (($_GET['whole'] ?? '') === '1') $room = null;

json_out(quote($db, $villa, $room, $ci, $co));
