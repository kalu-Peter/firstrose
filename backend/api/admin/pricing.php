<?php
/**
 * Pricing calendar.
 *
 *   GET    ?villa_id=&month=YYYY-MM&room=0|1..n
 *            → nightly prices. room 0 (default) = the "all rooms" layer.
 *   POST   {villa_id, room_number?, start_date, end_date, price, label?, weekdays?: [0..6]}
 *            → set a custom price on every night in [start_date, end_date] (inclusive).
 *              weekdays limits it to those days (0 = Sunday … 6 = Saturday).
 *   DELETE {villa_id, room_number?, start_date, end_date}  (body or query)
 *            → reset those nights back to the base price.
 *   PUT    {villa_id, base_price?, min_stay?}  → villa defaults.
 */
require_once __DIR__ . '/../../cors.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../lib/booking.php';

allow_methods('GET', 'POST', 'PUT', 'DELETE');
$me = require_admin();
$db = get_db();
$in = method() === 'GET' ? $_GET : body() + $_GET;

$villa = require_villa($db, $in['villa_id'] ?? '');
$room  = (int) (normalize_room($villa, $in['room_number'] ?? $in['room'] ?? null) ?? 0);   // 0 = all rooms

if (method() === 'GET') {
    [$from, $to] = month_range($in['month'] ?? null);

    $s = $db->prepare('SELECT room_number, date, price, label FROM price_overrides WHERE villa_id = ? AND date >= ? AND date < ?');
    $s->execute([$villa['id'], $from, $to]);
    $ov = [];
    foreach ($s->fetchAll() as $o) $ov[$o['date']][(int) $o['room_number']] = $o;

    $days = [];
    foreach (date_range($from, $to) as $d) {
        // Layer view: a room shows its own override, else the all-rooms one, else base
        $own  = $ov[$d][$room] ?? null;
        $all  = $room !== 0 ? ($ov[$d][0] ?? null) : null;
        $src  = $own ?? $all;
        $days[] = [
            'date'      => $d,
            'price'     => $src ? (float) $src['price'] : $villa['base_price'],
            'label'     => $src['label'] ?? null,
            'custom'    => (bool) $own,                         // set on THIS layer
            'inherited' => !$own && (bool) $all,                // from the all-rooms layer
            'room_overrides' => $room === 0 ? count(array_filter(array_keys($ov[$d] ?? []))) : 0,
        ];
    }
    json_out(['villa' => $villa, 'room_number' => $room, 'days' => $days]);
}

if (method() === 'PUT') {
    $fields = []; $params = [];
    if (array_key_exists('base_price', $in)) {
        $p = (float) $in['base_price'];
        if ($p <= 0 || $p > 10000000) json_error('Invalid base price');
        $fields[] = 'base_price = ?'; $params[] = $p;
    }
    if (array_key_exists('min_stay', $in)) {
        $m = (int) $in['min_stay'];
        if ($m < 1 || $m > 60) json_error('Invalid minimum stay');
        $fields[] = 'min_stay = ?'; $params[] = $m;
    }
    if (!$fields) json_error('Nothing to update');
    $params[] = $villa['id'];
    $db->prepare('UPDATE properties SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($params);
    json_out(get_villa($db, $villa['id']));
}

// POST / DELETE share the date range
$start = require_date($in['start_date'] ?? null, 'start_date');
$end   = require_date($in['end_date'] ?? null, 'end_date');
if ($start > $end) [$start, $end] = [$end, $start];
$nights = date_range($start, date('Y-m-d', strtotime("$end +1 day")));
if (count($nights) > 731) json_error('Range too long (max 2 years)');

if (method() === 'DELETE') {
    $s = $db->prepare('DELETE FROM price_overrides WHERE villa_id = ? AND room_number = ? AND date BETWEEN ? AND ?');
    $s->execute([$villa['id'], $room, $start, $end]);
    json_out(['success' => true, 'reset' => $s->rowCount()]);
}

// POST
$price = isset($in['price']) ? (float) $in['price'] : 0;
if ($price <= 0 || $price > 10000000) json_error('Invalid price');
$label    = mb_substr(trim((string) ($in['label'] ?? '')), 0, 100) ?: null;
$weekdays = isset($in['weekdays']) && is_array($in['weekdays']) && $in['weekdays']
    ? array_map('intval', $in['weekdays']) : null;

$up = $db->prepare(
    'INSERT INTO price_overrides (villa_id, room_number, date, price, label, created_by) VALUES (?, ?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE price = VALUES(price), label = VALUES(label), created_by = VALUES(created_by)'
);
$db->beginTransaction();
$count = 0;
foreach ($nights as $d) {
    if ($weekdays !== null && !in_array((int) date('w', strtotime($d)), $weekdays, true)) continue;
    $up->execute([$villa['id'], $room, $d, $price, $label, $me['id']]);
    $count++;
}
$db->commit();
json_out(['success' => true, 'updated' => $count]);
