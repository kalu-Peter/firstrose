<?php
/**
 * Public: published properties for the website.
 *   GET ?type=rent|sale   list
 *   GET ?id=              one listing
 * Image paths are relative to the backend URL (e.g. uploads/properties/2026/11/…jpg).
 */
require_once __DIR__ . '/../cors.php';
require_once __DIR__ . '/../lib/properties.php';

allow_methods('GET');
$db = get_db();

$clean = function (array $p): array {
    $out = property_public($p);
    unset($out['is_published'], $out['sort_order'], $out['created_at'], $out['updated_at']);
    return $out;
};

if (isset($_GET['id'])) {
    $p = find_property($db, (string) $_GET['id']);
    if (!$p || !$p['is_published']) json_error('Property not found', 404);
    json_out($clean($p));
}

$type = in_array($_GET['type'] ?? '', ['rent', 'sale'], true) ? $_GET['type'] : null;
$s = $db->prepare('SELECT * FROM properties WHERE is_published = 1' . ($type ? ' AND listing_type = ?' : '') . ' ORDER BY listing_type, sort_order, created_at, id');
$s->execute($type ? [$type] : []);
json_out(array_map($clean, $s->fetchAll()));
