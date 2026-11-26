<?php
/**
 * The logged-in admin.
 *   GET → profile
 *   PUT → update own name/email, or change password {current_password, new_password}
 */
require_once __DIR__ . '/../../cors.php';
require_once __DIR__ . '/../../auth.php';

allow_methods('GET', 'PUT');
$me = require_admin();
$db = get_db();

if (method() === 'GET') json_out(admin_public($me));

$in = body();
$fields = []; $params = [];

if (array_key_exists('name', $in)) {
    $name = trim((string) $in['name']);
    if ($name === '') json_error('Name cannot be empty');
    $fields[] = 'name = ?'; $params[] = mb_substr($name, 0, 100);
}
if (array_key_exists('email', $in)) {
    $email = trim((string) $in['email']) ?: null;
    if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) json_error('Invalid email address');
    $fields[] = 'email = ?'; $params[] = $email;
}
if (!empty($in['new_password'])) {
    if (!password_verify((string) ($in['current_password'] ?? ''), $me['password_hash'])) {
        json_error('Current password is incorrect', 403);
    }
    if (strlen($in['new_password']) < 8) json_error('New password must be at least 8 characters');
    $fields[] = 'password_hash = ?'; $params[] = password_hash($in['new_password'], PASSWORD_DEFAULT);
    // Sign out every other session
    $db->prepare('DELETE FROM admin_tokens WHERE admin_id = ? AND token <> ?')
       ->execute([$me['id'], hash_token(bearer_token())]);
}
if (!$fields) json_error('Nothing to update');

$params[] = $me['id'];
$db->prepare('UPDATE admins SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($params);

$s = $db->prepare('SELECT * FROM admins WHERE id = ?');
$s->execute([$me['id']]);
json_out(admin_public($s->fetch()));
