<?php
require_once __DIR__ . '/../../cors.php';
require_once __DIR__ . '/../../auth.php';

allow_methods('POST');
require_admin();

get_db()->prepare('DELETE FROM admin_tokens WHERE token = ?')->execute([hash_token(bearer_token())]);
json_out(['success' => true]);
