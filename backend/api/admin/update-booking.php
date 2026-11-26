<?php
/**
 * Booking status actions.
 *   POST {id, action: confirm|cancel|pending|toggle_deposit, force?: bool, notify?: bool}
 *   (legacy aliases: approve → confirm, reject → cancel)
 */
require_once __DIR__ . '/../../cors.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../lib/booking.php';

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
$room  = $booking['room_number'] ? "Room {$booking['room_number']}" : 'Whole property';
$set   = fn (string $sql, array $p) => $db->prepare("UPDATE bookings SET $sql WHERE id = ?")->execute([...$p, $id]);

switch ($action) {
    case 'confirm':
        if ($villa && empty($in['force']) && !is_bookable($db, $villa, nullable_int($booking['room_number']), $booking['check_in'], $booking['check_out'], $id)) {
            json_error('Cannot confirm: these dates overlap another confirmed booking or a blocked period.', 409, ['conflict' => true]);
        }
        $set('status = ?', ['confirmed']);
        if ($notify) send_mail(
            $booking['email'],
            'Your Booking is Confirmed — ' . SITE_NAME,
            "Dear {$booking['guest_name']},\n\nGreat news — your booking has been confirmed!\n\n" .
            "Booking   : #{$booking['id']}\nVilla     : {$booking['villa_name']} ($room)\n" .
            "Check-in  : {$booking['check_in']}\nCheck-out : {$booking['check_out']}\nGuests    : {$booking['guests']}\n" .
            ($booking['total_price'] ? 'Total     : ' . CURRENCY . ' ' . number_format((float) $booking['total_price']) . "\n" : '') .
            "\nPlease reach out if you have any questions.\n\n— The " . SITE_NAME . ' Team'
        );
        break;

    case 'cancel':
        $set('status = ?', ['cancelled']);
        if ($notify) send_mail(
            $booking['email'],
            'Booking Update — ' . SITE_NAME,
            "Dear {$booking['guest_name']},\n\nYour booking #{$booking['id']} for {$booking['villa_name']} " .
            "({$booking['check_in']} → {$booking['check_out']}) has been cancelled. " .
            "Please contact us if you'd like to explore other dates.\n\n— The " . SITE_NAME . ' Team'
        );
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

json_out(booking_public(find_booking($db, $id)));
