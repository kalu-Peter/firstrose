<?php
require_once __DIR__ . '/../../cors.php';
require_once __DIR__ . '/../../auth.php';

allow_methods('POST');

$in       = body();
$username = trim((string) ($in['username'] ?? ''));
$password = (string) ($in['password'] ?? '');
if ($username === '' || $password === '') json_error('Username and password are required');

$db   = get_db();
$stmt = $db->prepare('SELECT * FROM admins WHERE username = ? OR (email IS NOT NULL AND email = ?) LIMIT 1');
$stmt->execute([$username, $username]);
$admin = $stmt->fetch();

if ($admin && $admin['locked_until'] && strtotime($admin['locked_until']) > time()) {
    $mins = (int) ceil((strtotime($admin['locked_until']) - time()) / 60);
    json_error("Too many failed attempts. Try again in $mins minute(s).", 429);
}

// Always run password_verify so response time doesn't reveal whether the user exists
$hash = $admin['password_hash'] ?? password_hash(random_bytes(12), PASSWORD_DEFAULT);
if (!password_verify($password, $hash) || !$admin) {
    if ($admin) {
        $fails = (int) $admin['failed_attempts'] + 1;
        $lock  = $fails >= LOGIN_MAX_ATTEMPTS ? date('Y-m-d H:i:s', time() + LOGIN_LOCK_MINUTES * 60) : null;
        $db->prepare('UPDATE admins SET failed_attempts = ?, locked_until = ? WHERE id = ?')
           ->execute([$lock ? 0 : $fails, $lock, $admin['id']]);
    }
    json_error('Invalid username or password', 401);
}
if (!$admin['is_active']) json_error('This account has been disabled', 403);

if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
    $db->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
       ->execute([password_hash($password, PASSWORD_DEFAULT), $admin['id']]);
}

$token   = bin2hex(random_bytes(32));
$expires = date('Y-m-d H:i:s', time() + TOKEN_EXPIRY_HOURS * 3600);

$db->exec('DELETE FROM admin_tokens WHERE expires_at <= NOW()');
$db->prepare('INSERT INTO admin_tokens (admin_id, token, expires_at) VALUES (?, ?, ?)')
   ->execute([$admin['id'], hash_token($token), $expires]);
$db->prepare('UPDATE admins SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?')
   ->execute([$admin['id']]);

json_out(['token' => $token, 'expires_at' => $expires, 'admin' => admin_public($admin)]);
