<?php
/**
 * Public: nightly prices for a month. ?villa_id&month=YYYY-MM
 *
 * Returned as one single-day "rule" per night so the existing frontend
 * (useCurrentPrices / villa page) keeps working unchanged — and it now
 * reflects the base price set in the admin dashboard too.
 */
require_once __DIR__ . '/../cors.php';
require_once __DIR__ . '/../lib/booking.php';

allow_methods('GET');

$db    = get_db();
$villa = require_villa($db, $_GET['villa_id'] ?? '');
[$from, $to] = month_range($_GET['month'] ?? null);

$out = [];
foreach (nightly_prices($db, $villa, $from, $to) as $d => $byRoom) {
    $first = reset($byRoom);   // all-rooms / whole-villa price (room 1 for per-room villas)
    $out[] = [
        'villa_id'    => $villa['id'],
        'room_number' => null,
        'start_date'  => $d,
        'end_date'    => $d,
        'price'       => $first['price'],
        'label'       => $first['label'],
        'priority'    => $first['custom'] ? 1 : 0,
    ];
}
json_out($out);
