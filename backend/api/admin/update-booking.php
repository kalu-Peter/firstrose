<?php
/**
 * Booking status actions.
 *   POST {id, action: confirm|cancel|pending|toggle_deposit, force?: bool, notify?: bool}
 *   (legacy aliases: approve → confirm, reject → cancel)
 */
require_once __DIR__ . '/../../cors.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../lib/booking.php';
require_once __DIR__ . '/../../lib/notifications.php';

allow_methods('POST');
require_admin();

$in     = body();
$id     = (int) ($in['id'] ?? 0);
$action = ['approve' => 'confirm', 'reject' => 'cancel'][$in['action'] ?? ''] ?? ($in['action'] ?? '');
$notify = !array_key_exists('notify', $in) || !empty($in['notify']);

$db      = get_db();
$booking = $id ? find_booking($db, $id) : null;
if (!$booking) json_error('Booking not found', 404);

$villa = get_villa($db, $booking['villa_id']);
$set   = fn (string $sql, array $p) => $db->prepare("UPDATE bookings SET $sql WHERE id = ?")->execute([...$p, $id]);
$email = null;   // which guest email to send once the response is out

switch ($action) {
    case 'confirm':
        if ($villa && empty($in['force']) && !is_bookable($db, $villa, nullable_int($booking['room_number']), $booking['check_in'], $booking['check_out'], $id)) {
            json_error('Cannot confirm: these dates overlap another confirmed booking or a blocked period.', 409, ['conflict' => true]);
        }
        $set('status = ?', ['confirmed']);
        if ($booking['status'] !== 'confirmed') $email = 'confirmed';
        break;

    case 'cancel':
        $set('status = ?', ['cancelled']);
        if ($booking['status'] !== 'cancelled') $email = 'cancelled';
        break;

    case 'pending':
        $set('status = ?', ['pending']);
        break;

    case 'toggle_deposit':
        // A paid deposit holds the dates even while pending — check for overlap first
        if (!$booking['deposit_paid'] && $booking['status'] === 'pending' && $villa && empty($in['force'])
            && !is_bookable($db, $villa, nullable_int($booking['room_number']), $booking['check_in'], $booking['check_out'], $id)) {
            json_error('Marking the deposit paid would hold dates that overlap another booking or block.', 409, ['conflict' => true]);
        }
        $set('deposit_paid = ?', [$booking['deposit_paid'] ? 0 : 1]);
        break;

    default:
        json_error('Unknown action');
}

$updated = find_booking($db, $id);
$send    = $notify && $email !== null && MAIL_DRIVER !== 'off';

json_out_then(
    booking_public($updated) + ['guest_emailed' => $send],
    200,
    function () use ($send, $email, $updated) {
        if (!$send) return;
        $email === 'confirmed' ? notify_booking_confirmed($updated) : notify_booking_cancelled($updated);
    }
);
