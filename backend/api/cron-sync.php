<?php
/**
 * Web cron (alternative to running PHP from cron): syncs all calendars.
 *   GET /backend/api/cron-sync.php?key=<CRON_KEY>
 * Disabled unless CRON_KEY is set in backend/.env.
 */
require_once __DIR__ . '/../cors.php';
require_once __DIR__ . '/../lib/ical.php';

if (CRON_KEY === '' || !hash_equals(CRON_KEY, (string) ($_GET['key'] ?? ''))) json_error('Not found', 404);

$results = sync_all_feeds(get_db());
json_out([
    'synced' => count($results),
    'ok'     => count(array_filter($results, fn ($r) => $r['ok'])),
    'errors' => array_values(array_map(fn ($r) => "{$r['villa_id']}/{$r['source']}: {$r['error']}", array_filter($results, fn ($r) => !$r['ok']))),
]);
