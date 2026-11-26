<?php
/** Dashboard summary numbers. */
require_once __DIR__ . '/../../cors.php';
require_once __DIR__ . '/../../auth.php';

allow_methods('GET');
require_admin();
$db = get_db();

$counts = ['pending' => 0, 'confirmed' => 0, 'cancelled' => 0];
foreach ($db->query('SELECT status, COUNT(*) c FROM bookings GROUP BY status') as $r) {
    $counts[$r['status']] = (int) $r['c'];
}

$today = date('Y-m-d');
$week  = date('Y-m-d', strtotime('+7 days'));

$s = $db->prepare("SELECT COUNT(*) FROM bookings WHERE status = 'confirmed' AND check_in >= ? AND check_in < ?");
$s->execute([$today, $week]);
$arrivals = (int) $s->fetchColumn();

$s = $db->prepare("SELECT COUNT(*) FROM bookings WHERE status = 'confirmed' AND check_in <= ? AND check_out > ?");
$s->execute([$today, $today]);
$inHouse = (int) $s->fetchColumn();

[$mFrom, $mTo] = month_range(date('Y-m'));
$s = $db->prepare("SELECT COALESCE(SUM(total_price), 0) FROM bookings WHERE status = 'confirmed' AND check_in >= ? AND check_in < ?");
$s->execute([$mFrom, $mTo]);
$revenue = (float) $s->fetchColumn();

json_out([
    'counts'             => $counts + ['total' => array_sum($counts)],
    'arrivals_next_7'    => $arrivals,
    'in_house_today'     => $inHouse,
    'confirmed_revenue_this_month' => $revenue,
    'currency'           => CURRENCY,
]);
