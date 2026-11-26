<?php
/** Public: villa settings (base price, rooms, min stay). */
require_once __DIR__ . '/../cors.php';
require_once __DIR__ . '/../lib/booking.php';

allow_methods('GET');
json_out(all_villas(get_db()));
