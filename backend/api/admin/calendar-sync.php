<?php
/**
 * Calendar sync management (admin).
 *
 *   GET    ?villa_id=                     feeds + export links for one rental (or all feeds)
 *   POST   {action:"add", villa_id, room_number?, source, url}   add an import link and sync it now
 *   POST   {action:"sync", id?}                                  sync one feed, or all
 *   POST   {action:"export", villa_id, room_number?, platform?}  get/create an export link
 *   PUT    ?id=  {url?, source?, is_active?}
 *   DELETE ?id=                                                  remove a feed and its imported events
 */
require_once __DIR__ . '/../../cors.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../lib/ical.php';

allow_methods('GET', 'POST', 'PUT', 'DELETE');
$me = require_admin();
$db = get_db();

function find_feed(PDO $db, int $id): ?array {
    $s = $db->prepare('SELECT * FROM calendar_feeds WHERE id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

function feeds_for(PDO $db, ?string $villaId): array {
    $s = $db->prepare('SELECT * FROM calendar_feeds' . ($villaId ? ' WHERE villa_id = ?' : '') . ' ORDER BY villa_id, room_number IS NOT NULL, room_number, id');
    $s->execute($villaId ? [$villaId] : []);
    return array_map('feed_public', $s->fetchAll());
}

/** Existing export links for a rental (created on demand via action=export). */
function exports_for(PDO $db, string $villaId): array {
    $s = $db->prepare('SELECT room_number, platform, token FROM calendar_exports WHERE villa_id = ? ORDER BY room_number, platform');
    $s->execute([$villaId]);
    return array_map(fn ($x) => ['room_number' => (int) $x['room_number'] ?: null, 'platform' => $x['platform'], 'url' => export_url($x['token'])], $s->fetchAll());
}

function clean_source($v): string {
    $v = trim((string) $v);
    return $v === '' ? 'Airbnb' : mb_substr($v, 0, 50);
}

if (method() === 'GET') {
    $villaId = (string) ($_GET['villa_id'] ?? '');
    if ($villaId !== '') require_villa($db, $villaId);
    json_out([
        'feeds'   => feeds_for($db, $villaId ?: null),
        'exports' => $villaId !== '' ? exports_for($db, $villaId) : [],
        'last_auto_sync' => $db->query('SELECT MAX(last_synced_at) FROM calendar_feeds')->fetchColumn() ?: null,
        'cron_url_enabled' => CRON_KEY !== '',
    ]);
}

$in = body();

if (method() === 'POST') {
    $action = $in['action'] ?? '';

    if ($action === 'add') {
        $villa = require_villa($db, $in['villa_id'] ?? '');
        $room  = normalize_room($villa, $in['room_number'] ?? null);
        $url   = validate_feed_url((string) ($in['url'] ?? ''));
        $dup = $db->prepare('SELECT COUNT(*) FROM calendar_feeds WHERE villa_id = ? AND url = ?');
        $dup->execute([$villa['id'], $url]);
        if ($dup->fetchColumn()) json_error('This calendar link is already added for this property', 409);

        // Check the link actually works before saving it
        try {
            $count = count(parse_ical(fetch_ical($url)));
        } catch (Throwable $e) {
            json_error($e->getMessage(), 422);
        }
        $db->prepare('INSERT INTO calendar_feeds (villa_id, room_number, source, url, created_by) VALUES (?, ?, ?, ?, ?)')
           ->execute([$villa['id'], $room, clean_source($in['source'] ?? ''), $url, $me['id']]);
        $feed   = find_feed($db, (int) $db->lastInsertId());
        $result = sync_feed($db, $feed);
        json_out(['feed' => feed_public(find_feed($db, (int) $feed['id'])), 'result' => $result, 'events_in_link' => $count], 201);
    }

    if ($action === 'sync') {
        if (!empty($in['id'])) {
            $feed = find_feed($db, (int) $in['id']);
            if (!$feed) json_error('Calendar not found', 404);
            $result = sync_feed($db, $feed);
            json_out(['feed' => feed_public(find_feed($db, (int) $feed['id'])), 'result' => $result]);
        }
        $results = sync_all_feeds($db);
        json_out(['results' => $results, 'feeds' => feeds_for($db, null)]);
    }

    if ($action === 'export') {
        $villa    = require_villa($db, $in['villa_id'] ?? '');
        $room     = (int) (normalize_room($villa, $in['room_number'] ?? null) ?? 0);
        $platform = clean_source($in['platform'] ?? 'Airbnb');
        json_out(['url' => export_url(export_token($db, $villa['id'], $room, $platform)), 'room_number' => $room ?: null, 'platform' => $platform]);
    }

    json_error('Unknown action');
}

$id   = (int) ($_GET['id'] ?? $in['id'] ?? 0);
$feed = $id ? find_feed($db, $id) : null;
if (!$feed) json_error('Calendar not found', 404);

if (method() === 'DELETE') {
    $db->prepare('DELETE FROM calendar_feed_events WHERE feed_id = ?')->execute([$id]);
    $db->prepare('DELETE FROM calendar_feeds WHERE id = ?')->execute([$id]);
    json_out(['success' => true]);
}

// PUT
$fields = []; $params = [];
if (array_key_exists('url', $in))       { $fields[] = 'url = ?';       $params[] = validate_feed_url((string) $in['url']); }
if (array_key_exists('source', $in))    { $fields[] = 'source = ?';    $params[] = clean_source($in['source']); }
if (array_key_exists('is_active', $in)) { $fields[] = 'is_active = ?'; $params[] = !empty($in['is_active']) ? 1 : 0; }
if (!$fields) json_error('Nothing to update');
$params[] = $id;
$db->prepare('UPDATE calendar_feeds SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($params);

$feed = find_feed($db, $id);
$result = $feed['is_active'] && array_key_exists('url', $in) ? sync_feed($db, $feed) : null;
json_out(['feed' => feed_public(find_feed($db, $id)), 'result' => $result]);
