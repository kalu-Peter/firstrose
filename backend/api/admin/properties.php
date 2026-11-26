<?php
/**
 * Properties (admin).
 *
 *   GET    ?type=rent|sale            list (incl. unpublished)
 *   GET    ?id=                       one property
 *   POST   {listing_type, property_type, title, …}          create
 *   PUT    ?id=  {fields to change}                          edit (listing type & id are fixed)
 *   DELETE ?id=                                              admin role only; rentals with bookings can't be deleted
 */
require_once __DIR__ . '/../../cors.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../lib/properties.php';

allow_methods('GET', 'POST', 'PUT', 'DELETE');
$me = require_admin();
$db = get_db();

if (method() === 'GET') {
    if (isset($_GET['id'])) {
        $p = find_property($db, (string) $_GET['id']);
        if (!$p) json_error('Property not found', 404);
        json_out(property_public($p) + ['booking_count' => booking_count($db, $p['id'])]);
    }
    $type = in_array($_GET['type'] ?? '', ['rent', 'sale'], true) ? $_GET['type'] : null;
    $s = $db->prepare(
        'SELECT p.*, (SELECT COUNT(*) FROM bookings b WHERE b.villa_id = p.id) AS booking_count FROM properties p'
        . ($type ? ' WHERE listing_type = ?' : '') . ' ORDER BY listing_type, sort_order, created_at, id'
    );
    $s->execute($type ? [$type] : []);
    json_out(array_map(fn ($p) => property_public($p) + ['booking_count' => (int) $p['booking_count']], $s->fetchAll()));
}

function booking_count(PDO $db, string $id): int {
    $s = $db->prepare('SELECT COUNT(*) FROM bookings WHERE villa_id = ?');
    $s->execute([$id]);
    return (int) $s->fetchColumn();
}

function save_columns(PDO $db, string $sql, array $cols, array $extra = []): void {
    $db->prepare($sql)->execute([...array_values($cols), ...$extra]);
}

$in = body();

// ── Create ───────────────────────────────────────────────────────────────────
if (method() === 'POST') {
    $cols = validate_property($in + ['is_published' => true]);
    if (!isset($in['sort_order']) || $in['sort_order'] === '') {   // new listings go to the end
        $cols['sort_order'] = (int) $db->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM properties')->fetchColumn();
    }
    $id   = unique_property_id($db, slugify((string) ($in['id'] ?? '') ?: $cols['title']));
    $cols = ['id' => $id] + $cols + ['created_by' => $me['id']];
    $names = implode(', ', array_map(fn ($k) => "`$k`", array_keys($cols)));
    save_columns($db, "INSERT INTO properties ($names) VALUES (" . rtrim(str_repeat('?, ', count($cols)), ', ') . ')', $cols);
    json_out(property_public(find_property($db, $id)) + ['booking_count' => 0], 201);
}

// ── Edit / delete need an existing property ──────────────────────────────────
$id  = (string) ($_GET['id'] ?? $in['id'] ?? '');
$old = $id !== '' ? find_property($db, $id) : null;
if (!$old) json_error('Property not found', 404);

if (method() === 'DELETE') {
    if ($me['role'] !== 'admin') json_error('Only admins can delete properties', 403);
    $n = booking_count($db, $id);
    if ($n > 0) {
        json_error("This rental has $n booking(s), so it can't be deleted. Unpublish it instead to hide it from the website.", 409);
    }
    $db->beginTransaction();
    foreach (['blocked_dates', 'price_overrides'] as $t) $db->prepare("DELETE FROM $t WHERE villa_id = ?")->execute([$id]);
    $db->prepare('DELETE FROM properties WHERE id = ?')->execute([$id]);
    $db->commit();
    delete_unused_images($db, json_decode($old['images'] ?? '[]', true) ?: []);
    json_out(['success' => true]);
}

// PUT — merge changes onto the existing record, then validate the whole thing
$current = property_public($old);
$merged  = array_merge($current, array_intersect_key($in, $current));
$merged['listing_type'] = $old['listing_type'];   // can't switch rent ↔ sale (bookings depend on it)
$cols = validate_property($merged);

// Shrinking a rental's rooms must not orphan existing room bookings / blocks
if ($old['listing_type'] === 'rent' && $cols['room_count'] < (int) $old['room_count']) {
    foreach (['bookings' => "AND status <> 'cancelled'", 'blocked_dates' => ''] as $t => $extra) {
        $s = $db->prepare("SELECT COUNT(*) FROM $t WHERE villa_id = ? AND room_number > ? AND check_out >= CURDATE() $extra");
        $s->execute([$id, $cols['room_count']]);
        if ((int) $s->fetchColumn() > 0) {
            json_error("Can't reduce to {$cols['room_count']} room(s): upcoming " . ($t === 'bookings' ? 'bookings' : 'blocked dates') . ' use a higher room number. Move or cancel those first.', 409);
        }
    }
}

$sets = implode(', ', array_map(fn ($k) => "`$k` = ?", array_keys($cols)));
save_columns($db, "UPDATE properties SET $sets WHERE id = ?", $cols, [$id]);

// Keep stored villa names on bookings in sync with the title
if ($old['listing_type'] === 'rent' && $cols['title'] !== $old['title']) {
    $db->prepare('UPDATE bookings SET villa_name = ? WHERE villa_id = ?')->execute([$cols['title'], $id]);
}
$removed = array_diff(json_decode($old['images'] ?? '[]', true) ?: [], json_decode($cols['images'], true));
delete_unused_images($db, $removed);

json_out(property_public(find_property($db, $id)) + ['booking_count' => booking_count($db, $id)]);
