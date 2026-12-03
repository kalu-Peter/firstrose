<?php
/**
 * Public iCal export — paste this link into Airbnb → Calendar → Availability →
 * "Import calendar". The secret token identifies the property/room; no login.
 *
 *   GET /backend/api/ical.php?t=<token>
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/ical.php';

$token = (string) ($_GET['t'] ?? '');
if (!preg_match('/^[a-f0-9]{40}$/', $token)) { http_response_code(404); exit('Not found'); }

$db = get_db();
$s  = $db->prepare('SELECT * FROM calendar_exports WHERE token = ?');
$s->execute([$token]);
$x  = $s->fetch();
$villa = $x ? get_villa($db, $x['villa_id']) : null;
if (!$villa) { http_response_code(404); exit('Not found'); }

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: inline; filename="' . $villa['id'] . ($x['room_number'] ? '-room-' . $x['room_number'] : '') . '.ics"');
header('Cache-Control: no-cache, max-age=0');
echo build_export_ics($db, $villa, (int) $x['room_number'], $x['platform']);
