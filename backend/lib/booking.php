<?php
/**
 * Domain logic shared by public + admin endpoints:
 *   - villas     → the bookable rentals (`properties` with listing_type = 'rent')
 *   - occupancy  → which rooms are taken / blocked on each night
 *   - pricing    → effective nightly price per room
 *
 * Conventions
 *   • Date ranges are half-open: [check_in, check_out). The check-out day is
 *     not a night, so a guest can check in the day another checks out.
 *   • Multi-room villas (room_count > 1): room_number NULL on a booking/block
 *     means the WHOLE villa (all rooms).
 *   • Only CONFIRMED bookings (or any booking with a deposit paid) occupy rooms.
 *     Pending requests are reported separately but don't block dates.
 */

require_once __DIR__ . '/../db.php';

// ── Villas (bookable rentals) ─────────────────────────────────────────────────
// A "villa" is any property listed for rent: a set of individually bookable
// rooms (property_type = room, room_count = N) or a whole house (room_count = 1).

function villa_public(array $v): array {
    return [
        'id'           => $v['id'],
        'name'         => $v['title'],
        'base_price'   => (float) $v['base_price'],
        'room_count'   => (int) $v['room_count'],
        'min_stay'     => (int) $v['min_stay'],
        'currency'     => $v['currency'],
        'is_published' => (bool) $v['is_published'],
    ];
}

function all_villas(PDO $db): array {
    return array_map('villa_public', $db->query(
        "SELECT * FROM properties WHERE listing_type = 'rent' ORDER BY sort_order, created_at, id"
    )->fetchAll());
}

function get_villa(PDO $db, string $id): ?array {
    $s = $db->prepare("SELECT * FROM properties WHERE id = ? AND listing_type = 'rent'");
    $s->execute([$id]);
    $v = $s->fetch();
    return $v ? villa_public($v) : null;
}

function require_villa(PDO $db, $id): array {
    $v = is_string($id) && $id !== '' ? get_villa($db, $id) : null;
    if (!$v) json_error('Unknown villa', 404);
    return $v;
}

/** Validate a room number for a villa. Returns null for "whole villa". */
function normalize_room(array $villa, $room): ?int {
    $room = nullable_int($room);
    if ($villa['room_count'] <= 1) return null;           // single-unit villa: no rooms
    if ($room === null || $room === 0) return null;
    if ($room < 1 || $room > $villa['room_count']) json_error('Invalid room number');
    return $room;
}

/** Room numbers a booking/block touches. */
function rooms_of(array $villa, ?int $room): array {
    return $room === null ? range(1, max(1, $villa['room_count'])) : [$room];
}

// ── Occupancy ─────────────────────────────────────────────────────────────────

/**
 * Night-by-night occupancy for [from, to).
 *
 * Returns [date => [
 *   'rooms'   => [roomNo => ['type' => 'booking'|'block', 'id' => int, 'label' => string]],
 *   'pending' => [booking ids requesting this night],
 * ]]
 */
function occupancy(PDO $db, array $villa, string $from, string $to, ?int $excludeBookingId = null): array {
    $days = [];
    foreach (date_range($from, $to) as $d) $days[$d] = ['rooms' => [], 'pending' => []];
    if (!$days) return $days;

    $s = $db->prepare(
        "SELECT id, room_number, check_in, check_out, guest_name, status, deposit_paid
           FROM bookings
          WHERE villa_id = ? AND status <> 'cancelled' AND check_in < ? AND check_out > ? AND id <> ?"
    );
    $s->execute([$villa['id'], $to, $from, $excludeBookingId ?? 0]);
    $bookings = $s->fetchAll();

    $s = $db->prepare('SELECT id, room_number, check_in, check_out, source, note FROM blocked_dates WHERE villa_id = ? AND check_in < ? AND check_out > ?');
    $s->execute([$villa['id'], $to, $from]);
    $blocks = $s->fetchAll();

    // Blocks first, bookings second → a real booking wins the label on overlap
    foreach ($blocks as $b) {
        $rooms = rooms_of($villa, normalize_room_silent($villa, $b['room_number']));
        foreach (date_range(max($from, $b['check_in']), min($to, $b['check_out'])) as $d) {
            foreach ($rooms as $r) {
                $days[$d]['rooms'][$r] = ['type' => 'block', 'id' => (int) $b['id'], 'label' => $b['source'] . ($b['note'] ? " · {$b['note']}" : '')];
            }
        }
    }
    foreach ($bookings as $b) {
        $occupies = $b['status'] === 'confirmed' || (int) $b['deposit_paid'] === 1;
        $rooms    = rooms_of($villa, normalize_room_silent($villa, $b['room_number']));
        foreach (date_range(max($from, $b['check_in']), min($to, $b['check_out'])) as $d) {
            if (!$occupies) { $days[$d]['pending'][] = (int) $b['id']; continue; }
            foreach ($rooms as $r) {
                $days[$d]['rooms'][$r] = ['type' => 'booking', 'id' => (int) $b['id'], 'label' => $b['guest_name']];
            }
        }
    }
    return $days;
}

/** Like normalize_room() but never errors — for rows already in the DB. */
function normalize_room_silent(array $villa, $room): ?int {
    $room = nullable_int($room);
    if ($villa['room_count'] <= 1 || !$room || $room > $villa['room_count']) return null;
    return $room;
}

/** Summarise one night: available | partial | booked | blocked. */
function day_status(array $villa, array $day): string {
    $total = max(1, $villa['room_count']);
    $used  = count($day['rooms']);
    if ($used === 0) return 'available';
    if ($used < $total) return 'partial';
    foreach ($day['rooms'] as $r) if ($r['type'] === 'booking') return 'booked';
    return 'blocked';
}

/** Rooms free on every night of [from, to). */
function free_rooms(PDO $db, array $villa, string $from, string $to, ?int $excludeBookingId = null): array {
    $free = range(1, max(1, $villa['room_count']));
    foreach (occupancy($db, $villa, $from, $to, $excludeBookingId) as $day) {
        $free = array_values(array_diff($free, array_keys($day['rooms'])));
    }
    return $free;
}

/** Can a stay for $room (null = whole villa) be confirmed without overlap? */
function is_bookable(PDO $db, array $villa, ?int $room, string $from, string $to, ?int $excludeBookingId = null): bool {
    $free = free_rooms($db, $villa, $from, $to, $excludeBookingId);
    return !array_diff(rooms_of($villa, $room), $free);
}

// ── Pricing ───────────────────────────────────────────────────────────────────

/**
 * Effective nightly price per room for [from, to).
 * Room-specific override > all-rooms override (room 0) > villa base price.
 *
 * Returns [date => [roomNo => ['price' => float, 'label' => ?string, 'custom' => bool]]]
 */
function nightly_prices(PDO $db, array $villa, string $from, string $to): array {
    $s = $db->prepare('SELECT room_number, date, price, label FROM price_overrides WHERE villa_id = ? AND date >= ? AND date < ?');
    $s->execute([$villa['id'], $from, $to]);
    $ov = [];
    foreach ($s->fetchAll() as $o) $ov[$o['date']][(int) $o['room_number']] = $o;

    $rooms = $villa['room_count'] > 1 ? range(1, $villa['room_count']) : [0];
    $out   = [];
    foreach (date_range($from, $to) as $d) {
        foreach ($rooms as $r) {
            $o = $ov[$d][$r] ?? $ov[$d][0] ?? null;
            $out[$d][$r] = $o
                ? ['price' => (float) $o['price'], 'label' => $o['label'], 'custom' => true]
                : ['price' => $villa['base_price'], 'label' => null, 'custom' => false];
        }
    }
    return $out;
}

/** Total price for a stay. $room null on a multi-room villa = all rooms. */
function quote(PDO $db, array $villa, ?int $room, string $from, string $to): array {
    $rooms = $villa['room_count'] > 1 ? rooms_of($villa, $room) : [0];
    $daily = [];
    foreach (nightly_prices($db, $villa, $from, $to) as $d => $byRoom) {
        $price = 0; $label = null;
        foreach ($rooms as $r) { $price += $byRoom[$r]['price']; $label = $label ?? $byRoom[$r]['label']; }
        $daily[] = ['date' => $d, 'price' => $price, 'label' => $label];
    }
    return [
        'villa_id'     => $villa['id'],
        'room_number'  => $room,
        'nights'       => count($daily),
        'total_price'  => array_sum(array_column($daily, 'price')),
        'daily_prices' => $daily,
        'currency'     => $villa['currency'],
    ];
}

// ── Bookings ──────────────────────────────────────────────────────────────────

function booking_public(array $b): array {
    $b['id']           = (int) $b['id'];
    $b['guests']       = (int) $b['guests'];
    $b['room_number']  = $b['room_number'] !== null ? (int) $b['room_number'] : null;
    $b['deposit_paid'] = (bool) $b['deposit_paid'];
    $b['total_price']  = $b['total_price'] !== null ? (float) $b['total_price'] : null;
    $b['nights']       = (int) ((strtotime($b['check_out']) - strtotime($b['check_in'])) / 86400);
    return $b;
}

function find_booking(PDO $db, int $id): ?array {
    $s = $db->prepare('SELECT * FROM bookings WHERE id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

/** Validate + normalise booking input. Returns columns ready to save. */
function validate_booking_input(PDO $db, array $in, bool $partial = false, ?array $existing = null): array {
    $out = [];
    $villa = $existing ? get_villa($db, $existing['villa_id']) : null;

    if (!$partial || array_key_exists('villa_id', $in)) {
        $villa = require_villa($db, $in['villa_id'] ?? '');
        $out['villa_id']   = $villa['id'];
        $out['villa_name'] = $villa['name'];
    }
    foreach (['guest_name' => 100, 'email' => 150] as $f => $max) {
        if (!$partial || array_key_exists($f, $in)) {
            $v = trim((string) ($in[$f] ?? ''));
            if ($v === '') json_error("Missing required field: $f");
            if (mb_strlen($v) > $max) json_error("$f is too long");
            $out[$f] = $v;
        }
    }
    if (isset($out['email']) && !filter_var($out['email'], FILTER_VALIDATE_EMAIL)) json_error('Invalid email address');
    if (array_key_exists('phone', $in))   $out['phone']   = mb_substr(trim((string) $in['phone']), 0, 30) ?: null;
    if (array_key_exists('message', $in)) $out['message'] = trim((string) $in['message']) ?: null;

    $ci = $in['check_in']  ?? $existing['check_in']  ?? null;
    $co = $in['check_out'] ?? $existing['check_out'] ?? null;
    if (!$partial || isset($in['check_in']) || isset($in['check_out'])) {
        require_date($ci, 'check_in');
        require_date($co, 'check_out');
        if ($ci >= $co) json_error('Check-out must be after check-in');
        $out['check_in'] = $ci; $out['check_out'] = $co;
    }
    if (!$partial || array_key_exists('guests', $in)) {
        $g = (int) ($in['guests'] ?? 0);
        if ($g < 1 || $g > 50) json_error('Invalid number of guests');
        $out['guests'] = $g;
    }
    if (!$partial || array_key_exists('room_number', $in) || isset($out['villa_id'])) {
        $out['room_number'] = normalize_room($villa, $in['room_number'] ?? ($existing['room_number'] ?? null));
    }
    return [$out, $villa];
}
