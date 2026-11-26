<?php
/**
 * Dashboard users. Requires role = admin (staff can't manage users).
 *
 *   GET                                   list
 *   POST   {username, name, email?, password, role: admin|staff}
 *   PUT    ?id=  {name?, email?, role?, is_active?, password?}
 *   DELETE ?id=
 *
 * Guards: you can't delete, disable or demote yourself, and the last active
 * admin can never be removed.
 */
require_once __DIR__ . '/../../cors.php';
require_once __DIR__ . '/../../auth.php';

allow_methods('GET', 'POST', 'PUT', 'DELETE');
$me = require_admin('admin');
$db = get_db();

const ROLES = ['admin', 'staff'];

function find_admin(PDO $db, int $id): ?array {
    $s = $db->prepare('SELECT * FROM admins WHERE id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

function other_active_admins(PDO $db, int $exceptId): int {
    $s = $db->prepare("SELECT COUNT(*) FROM admins WHERE role = 'admin' AND is_active = 1 AND id <> ?");
    $s->execute([$exceptId]);
    return (int) $s->fetchColumn();
}

function clean_email($v): ?string {
    $e = trim((string) $v) ?: null;
    if ($e && !filter_var($e, FILTER_VALIDATE_EMAIL)) json_error('Invalid email address');
    return $e;
}

function assert_unique(PDO $db, string $col, ?string $val, int $exceptId = 0): void {
    if ($val === null) return;
    $s = $db->prepare("SELECT COUNT(*) FROM admins WHERE $col = ? AND id <> ?");
    $s->execute([$val, $exceptId]);
    if ($s->fetchColumn()) json_error(ucfirst($col) . ' is already in use', 409);
}

if (method() === 'GET') {
    $rows = $db->query('SELECT * FROM admins ORDER BY role, name, username')->fetchAll();
    json_out(array_map('admin_public', $rows));
}

$in = body();

if (method() === 'POST') {
    $username = strtolower(trim((string) ($in['username'] ?? '')));
    if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) json_error('Username must be 3-50 characters: letters, numbers, . _ -');
    $name  = trim((string) ($in['name'] ?? '')) ?: $username;
    $email = clean_email($in['email'] ?? null);
    $role  = in_array($in['role'] ?? '', ROLES, true) ? $in['role'] : 'staff';
    $pw    = (string) ($in['password'] ?? '');
    if (strlen($pw) < 8) json_error('Password must be at least 8 characters');
    assert_unique($db, 'username', $username);
    assert_unique($db, 'email', $email);

    $db->prepare('INSERT INTO admins (username, name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, 1)')
       ->execute([$username, mb_substr($name, 0, 100), $email, password_hash($pw, PASSWORD_DEFAULT), $role]);
    json_out(admin_public(find_admin($db, (int) $db->lastInsertId())), 201);
}

$id   = (int) ($_GET['id'] ?? $in['id'] ?? 0);
$user = $id ? find_admin($db, $id) : null;
if (!$user) json_error('User not found', 404);
$isSelf = (int) $user['id'] === (int) $me['id'];

if (method() === 'DELETE') {
    if ($isSelf) json_error("You can't delete your own account");
    if ($user['role'] === 'admin' && other_active_admins($db, $id) === 0) json_error("Can't delete the last admin");
    $db->prepare('DELETE FROM admin_tokens WHERE admin_id = ?')->execute([$id]);
    $db->prepare('DELETE FROM admins WHERE id = ?')->execute([$id]);
    json_out(['success' => true]);
}

// PUT
$fields = []; $params = []; $revoke = false;
if (array_key_exists('name', $in)) {
    $n = trim((string) $in['name']);
    if ($n === '') json_error('Name cannot be empty');
    $fields[] = 'name = ?'; $params[] = mb_substr($n, 0, 100);
}
if (array_key_exists('email', $in)) {
    $e = clean_email($in['email']);
    assert_unique($db, 'email', $e, $id);
    $fields[] = 'email = ?'; $params[] = $e;
}
if (array_key_exists('role', $in)) {
    if (!in_array($in['role'], ROLES, true)) json_error('Invalid role');
    if ($in['role'] !== $user['role']) {
        if ($isSelf) json_error("You can't change your own role");
        if ($user['role'] === 'admin' && other_active_admins($db, $id) === 0) json_error("Can't demote the last admin");
        $fields[] = 'role = ?'; $params[] = $in['role'];
    }
}
if (array_key_exists('is_active', $in)) {
    $active = !empty($in['is_active']);
    if (!$active) {
        if ($isSelf) json_error("You can't disable your own account");
        if ($user['role'] === 'admin' && other_active_admins($db, $id) === 0) json_error("Can't disable the last admin");
        $revoke = true;
    }
    $fields[] = 'is_active = ?'; $params[] = $active ? 1 : 0;
    if ($active) { $fields[] = 'failed_attempts = 0'; $fields[] = 'locked_until = NULL'; }
}
if (!empty($in['password'])) {
    if (strlen($in['password']) < 8) json_error('Password must be at least 8 characters');
    $fields[] = 'password_hash = ?'; $params[] = password_hash($in['password'], PASSWORD_DEFAULT);
    $fields[] = 'failed_attempts = 0'; $fields[] = 'locked_until = NULL';
    $revoke = !$isSelf;
}
if (!$fields) json_error('Nothing to update');

$params[] = $id;
$db->prepare('UPDATE admins SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($params);
if ($revoke) $db->prepare('DELETE FROM admin_tokens WHERE admin_id = ?')->execute([$id]);
json_out(admin_public(find_admin($db, $id)));
