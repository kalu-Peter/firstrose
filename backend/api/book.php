<?php
/** Public: guest submits a booking request (saved as `pending`). */
require_once __DIR__ . '/../cors.php';
require_once __DIR__ . '/../lib/booking.php';

allow_methods('POST');

$db = get_db();
$in = body();

// Honeypot — real users never fill this hidden field
if (!empty($in['website'])) json_out(['success' => true, 'booking_id' => 0]);

[$data, $villa] = validate_booking_input($db, $in);

if ($data['check_in'] < date('Y-m-d')) json_error('Check-in date is in the past');
$nights = count(date_range($data['check_in'], $data['check_out']));
if ($nights < $villa['min_stay']) json_error("Minimum stay is {$villa['min_stay']} nights");

if (!is_bookable($db, $villa, $data['room_number'], $data['check_in'], $data['check_out'])) {
    json_error('Sorry, those dates are no longer available. Please pick different dates.', 409);
}

$q = quote($db, $villa, $data['room_number'], $data['check_in'], $data['check_out']);

$stmt = $db->prepare(
    "INSERT INTO bookings (villa_id, villa_name, guest_name, email, phone, check_in, check_out, guests,
                           total_price, message, room_number, status, source)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'website')"
);
$stmt->execute([
    $data['villa_id'], $data['villa_name'], $data['guest_name'], $data['email'], $data['phone'] ?? null,
    $data['check_in'], $data['check_out'], $data['guests'], $q['total_price'], $data['message'] ?? null,
    $data['room_number'],
]);
$id = (int) $db->lastInsertId();

$room = $data['room_number'] ? "Room {$data['room_number']}" : 'Whole property';
send_mail(
    ADMIN_EMAIL,
    '[' . SITE_NAME . "] New Booking Request #$id — {$data['villa_name']}",
    "A new booking request has been received.\n\n" .
    "Booking ID : #$id\nVilla      : {$data['villa_name']} ($room)\n" .
    "Guest      : {$data['guest_name']}\nEmail      : {$data['email']}\n" .
    'Phone      : ' . ($data['phone'] ?? 'N/A') . "\n" .
    "Check-in   : {$data['check_in']}\nCheck-out  : {$data['check_out']} ($nights nights)\n" .
    "Guests     : {$data['guests']}\nEst. total : {$q['currency']} " . number_format($q['total_price']) . "\n" .
    'Message    : ' . ($data['message'] ?? '—') . "\n\n" .
    'Log in to the admin dashboard to confirm or cancel this booking.',
    $data['email']
);

json_out(['success' => true, 'booking_id' => $id, 'total_price' => $q['total_price'], 'nights' => $nights], 201);
