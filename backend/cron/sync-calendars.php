<?php
// Cron job: sync all imported calendars (Airbnb etc.).
//
// cPanel → Cron Jobs → "Once Per Fifteen Minutes" (*/15 * * * *), command:
//   /usr/local/bin/php /home/<cpanel-user>/public_html/backend/cron/sync-calendars.php >/dev/null 2>&1
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once __DIR__ . '/../lib/ical.php';

$db = get_db();
foreach (sync_all_feeds($db) as $id => $r) {
    $line = sprintf('[%s] feed #%d %s/%s: ', date('Y-m-d H:i:s'), $id, $r['villa_id'], $r['source'])
          . ($r['ok'] ? "ok, {$r['events']} reservations (+{$r['added']} / -{$r['removed']})" . ($r['conflicts'] ? ', ' . count($r['conflicts']) . ' overlap(s)!' : '')
                      : 'ERROR ' . $r['error']);
    echo $line, PHP_EOL;
}
