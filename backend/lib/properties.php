<?php
/**
 * Properties: rentals (room | house) and listings for sale (house | plot).
 * Rentals double as the bookable "villas" used by bookings/pricing/availability.
 */

require_once __DIR__ . '/../db.php';

const PROPERTY_TYPES = ['rent' => ['room', 'house'], 'sale' => ['house', 'plot']];
const LAND_UNITS     = ['sqm', 'acres', 'hectares'];
const SALE_STATUSES  = ['available', 'under_offer', 'sold'];
const CURRENCIES     = ['KSH', 'USD', 'EUR'];
const UPLOAD_DIR     = 'uploads/properties';   // relative to backend/

function property_public(array $p): array {
    $num = fn ($v) => $v === null ? null : (float) $v;
    $int = fn ($v) => $v === null ? null : (int) $v;
    return [
        'id'             => $p['id'],
        'listing_type'   => $p['listing_type'],
        'property_type'  => $p['property_type'],
        'title'          => $p['title'],
        'location'       => $p['location'],
        'summary'        => $p['summary'],
        'description'    => $p['description'],
        'features'       => json_decode($p['features'] ?? '[]', true) ?: [],
        'images'         => json_decode($p['images'] ?? '[]', true) ?: [],
        'bedrooms'       => $int($p['bedrooms']),
        'bathrooms'      => $int($p['bathrooms']),
        'base_price'     => $num($p['base_price']),
        'room_count'     => (int) $p['room_count'],
        'min_stay'       => (int) $p['min_stay'],
        'max_guests'     => $int($p['max_guests']),
        'sale_price'     => $num($p['sale_price']),
        'land_size'      => $num($p['land_size']),
        'land_size_unit' => $p['land_size_unit'],
        'floor_area_sqm' => $num($p['floor_area_sqm']),
        'sale_status'    => $p['sale_status'],
        'currency'       => $p['currency'],
        'is_published'   => (bool) $p['is_published'],
        'sort_order'     => (int) $p['sort_order'],
        'created_at'     => $p['created_at'],
        'updated_at'     => $p['updated_at'],
    ];
}

function find_property(PDO $db, string $id): ?array {
    $s = $db->prepare('SELECT * FROM properties WHERE id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

function slugify(string $s): string {
    $s = strtolower(trim(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s));
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    return substr($s, 0, 45) ?: 'property';
}

function unique_property_id(PDO $db, string $base): string {
    $id = $base; $n = 2;
    while (find_property($db, $id)) $id = substr($base, 0, 45) . '-' . $n++;
    return $id;
}

/** Only accept image paths we issued (no ../ tricks, no external URLs). */
function is_upload_path($p): bool {
    return is_string($p) && preg_match('#^' . UPLOAD_DIR . '/\d{4}/\d{2}/[a-f0-9]{16,32}\.(jpg|png|webp)$#', $p) === 1;
}

/**
 * Validate a full property record (create, or existing merged with changes).
 * Returns DB-ready columns. listing_type must already be set.
 */
function validate_property(array $in): array {
    $lt = $in['listing_type'] ?? '';
    if (!isset(PROPERTY_TYPES[$lt])) json_error('Choose whether the property is for rent or for sale');
    $pt = $in['property_type'] ?? '';
    if (!in_array($pt, PROPERTY_TYPES[$lt], true)) {
        json_error($lt === 'rent' ? 'A rental must be a room or a full house' : 'A property for sale must be a house or a plot');
    }

    $str = function (string $k, int $max, bool $required = false) use ($in): ?string {
        $v = trim((string) ($in[$k] ?? ''));
        if ($v === '') { if ($required) json_error("Missing required field: $k"); return null; }
        if (mb_strlen($v) > $max) json_error("$k is too long (max $max characters)");
        return $v;
    };
    $numOrNull = function (string $k, float $min, float $max, string $label) use ($in): ?float {
        $v = $in[$k] ?? null;
        if ($v === null || $v === '') return null;
        if (!is_numeric($v) || $v < $min || $v > $max) json_error("Invalid $label");
        return (float) $v;
    };
    $intOrNull = fn (string $k, int $min, int $max, string $label) => ($r = $numOrNull($k, $min, $max, $label)) === null ? null : (int) $r;

    $features = $in['features'] ?? [];
    if (!is_array($features)) json_error('features must be a list');
    $features = array_values(array_unique(array_filter(array_map(fn ($f) => mb_substr(trim((string) $f), 0, 80), $features))));
    if (count($features) > 40) json_error('Too many features (max 40)');

    $images = $in['images'] ?? [];
    if (!is_array($images)) json_error('images must be a list');
    $images = array_values(array_unique($images));
    foreach ($images as $img) if (!is_upload_path($img)) json_error('Invalid image reference');
    if (count($images) > 40) json_error('Too many photos (max 40)');

    $out = [
        'listing_type'   => $lt,
        'property_type'  => $pt,
        'title'          => $str('title', 150, true),
        'location'       => $str('location', 150),
        'summary'        => $str('summary', 255),
        'description'    => $str('description', 20000),
        'features'       => json_encode($features, JSON_UNESCAPED_UNICODE),
        'images'         => json_encode($images, JSON_UNESCAPED_SLASHES),
        'bedrooms'       => $pt === 'plot' ? null : $intOrNull('bedrooms', 0, 50, 'number of bedrooms'),
        'bathrooms'      => $pt === 'plot' ? null : $intOrNull('bathrooms', 0, 50, 'number of bathrooms'),
        'currency'       => in_array($in['currency'] ?? 'KSH', CURRENCIES, true) ? ($in['currency'] ?? 'KSH') : json_error('Invalid currency'),
        'is_published'   => !empty($in['is_published']) ? 1 : 0,
        'sort_order'     => (int) ($in['sort_order'] ?? 0),
    ];

    if ($lt === 'rent') {
        $price = $numOrNull('base_price', 1, 10000000, 'nightly price');
        if ($price === null) json_error('Set the price per night');
        $rooms = $pt === 'room' ? ($intOrNull('room_count', 1, 20, 'number of rooms') ?? 1) : 1;
        $out += [
            'base_price' => $price, 'room_count' => $rooms,
            'min_stay'   => $intOrNull('min_stay', 1, 60, 'minimum stay') ?? 1,
            'max_guests' => $intOrNull('max_guests', 1, 100, 'number of guests'),
            'sale_price' => null, 'land_size' => null, 'land_size_unit' => null, 'floor_area_sqm' => null,
            'sale_status' => 'available',
        ];
    } else {
        $land = $numOrNull('land_size', 0.01, 100000000, 'land size');
        $unit = $in['land_size_unit'] ?? null;
        if ($land !== null && !in_array($unit, LAND_UNITS, true)) json_error('Choose a unit for the land size');
        $out += [
            'base_price' => null, 'room_count' => 1, 'min_stay' => 1, 'max_guests' => null,
            'sale_price'     => $numOrNull('sale_price', 1, 999999999999, 'sale price'),   // null = price on request
            'land_size'      => $land,
            'land_size_unit' => $land === null ? null : $unit,
            'floor_area_sqm' => $pt === 'plot' ? null : $numOrNull('floor_area_sqm', 1, 1000000, 'floor area'),
            'sale_status'    => in_array($in['sale_status'] ?? 'available', SALE_STATUSES, true) ? ($in['sale_status'] ?? 'available') : json_error('Invalid sale status'),
        ];
    }
    return $out;
}

/** Delete image files no property references any more. */
function delete_unused_images(PDO $db, array $paths): void {
    foreach ($paths as $p) {
        if (!is_upload_path($p)) continue;
        $s = $db->prepare('SELECT COUNT(*) FROM properties WHERE images LIKE ?');
        $s->execute(['%' . $p . '%']);
        if ((int) $s->fetchColumn() === 0) @unlink(__DIR__ . '/../' . $p);
    }
}
