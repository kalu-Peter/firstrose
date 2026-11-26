<?php
/**
 * Public availability.
 *
 *   ?villa_id=…&check_in=…&check_out=…   → which rooms are free for that stay
 *   ?villa_id=…&month=YYYY-MM             → per-night status for a calendar
 *                                           (no guest details exposed)
 */
require_once __DIR__ . '/../cors.php';
require_once __DIR__ . '/../lib/booking.php';

allow_methods('GET');

$db    = get_db();
$villa = require_villa($db, $_GET['villa_id'] ?? '');

if (isset($_GET['month'])) {
    [$from, $to] = month_range($_GET['month']);
    $days = [];
    foreach (occupancy($db, $villa, $from, $to) as $d => $day) {
        $st = day_status($villa, $day);
        $days[] = [
            'date'            => $d,
            'status'          => in_array($st, ['booked', 'blocked'], true) ? 'unavailable' : $st,
            'available_rooms' => array_values(array_diff(range(1, max(1, $villa['room_count'])), array_keys($day['rooms']))),
        ];
    }
    json_out(['villa_id' => $villa['id'], 'days' => $days]);
}

$ci = require_date($_GET['check_in'] ?? null, 'check_in');
$co = require_date($_GET['check_out'] ?? null, 'check_out');
if ($ci >= $co) json_error('check_out must be after check_in');

$total = max(1, $villa['room_count']);
$free  = free_rooms($db, $villa, $ci, $co);

json_out([
    'villa_id'        => $villa['id'],
    'total_rooms'     => $total,
    'available_rooms' => $free,
    'booked_rooms'    => array_values(array_diff(range(1, $total), $free)),
    'available_count' => count($free),
    'fully_blocked'   => count($free) === 0,
]);
