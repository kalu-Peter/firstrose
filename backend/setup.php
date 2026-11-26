<?php
/**
 * Firstrose — one-time web setup (for hosts without SSH, e.g. cPanel).
 * Runs the migrations and creates the first admin account.
 * Locks itself once an admin exists. Delete it after use anyway.
 *
 * With SSH / locally, prefer:  php backend/migrate.php --create-admin=… --password=…
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/migrate.php';

$db       = get_db();
$messages = array_map(fn ($m) => ['ok', $m], run_migrations($db));
$hasAdmin = (int) $db->query('SELECT COUNT(*) FROM admins')->fetchColumn() > 0;
$done     = false;

if (!$hasAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = strtolower(trim($_POST['username'] ?? ''));
    $name     = trim($_POST['name'] ?? '') ?: $username;
    $email    = trim($_POST['email'] ?? '') ?: null;
    $password = $_POST['password'] ?? '';

    if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
        $messages[] = ['error', 'Username must be 3-50 characters: letters, numbers, . _ -'];
    } elseif (strlen($password) < 8) {
        $messages[] = ['error', 'Password must be at least 8 characters.'];
    } elseif ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $messages[] = ['error', 'Invalid email address.'];
    } else {
        $db->prepare("INSERT INTO admins (username, name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, 'admin', 1)")
           ->execute([$username, $name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        $messages[] = ['ok', "Admin account '$username' created."];
        $done = $hasAdmin = true;
    }
}
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Firstrose Setup</title>
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    body { font-family: system-ui, sans-serif; background: #f7f5f2; margin: 0; display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 16px; }
    .card { background: #fff; border-radius: 12px; padding: 32px; width: 100%; max-width: 440px; box-shadow: 0 4px 24px rgba(0,0,0,.08); }
    h1 { margin: 0 0 6px; font-size: 1.4rem; }
    .sub { color: #666; font-size: .875rem; margin-bottom: 20px; }
    .warn { background: #fffbeb; border: 1px solid #f59e0b; border-radius: 8px; padding: 12px 14px; font-size: .85rem; color: #92400e; margin-bottom: 20px; }
    .msg { border-radius: 8px; padding: 10px 14px; font-size: .875rem; margin-bottom: 10px; }
    .msg.ok { background: #d1fae5; color: #065f46; } .msg.error { background: #fee2e2; color: #991b1b; }
    label { display: block; font-size: .875rem; font-weight: 500; margin-bottom: 4px; }
    input { width: 100%; padding: 10px 12px; border: 1px solid #d1d5db; border-radius: 8px; font-size: .9rem; margin-bottom: 14px; }
    button { width: 100%; padding: 11px; background: #9f1239; color: #fff; border: none; border-radius: 8px; font-size: .9rem; font-weight: 600; cursor: pointer; }
  </style>
</head>
<body>
<div class="card">
  <h1>Firstrose Setup</h1>
  <p class="sub">Database tables are created/updated automatically when this page loads.</p>
  <div class="warn"><strong>Delete <code>setup.php</code></strong> from the server once you're done.</div>
  <?php foreach ($messages as [$type, $text]): ?>
    <div class="msg <?= $type ?>"><?= htmlspecialchars($text) ?></div>
  <?php endforeach; ?>
  <?php if ($hasAdmin): ?>
    <div class="msg ok"><?= $done ? 'Setup complete.' : 'Database is up to date. An admin already exists, so account creation is locked.' ?>
      Sign in at <code>/admin/login</code>.</div>
  <?php else: ?>
    <form method="POST">
      <label for="u">Username</label><input id="u" name="username" required minlength="3" value="admin">
      <label for="n">Full name</label><input id="n" name="name">
      <label for="e">Email (optional)</label><input id="e" name="email" type="email">
      <label for="p">Password</label><input id="p" name="password" type="password" required minlength="8" placeholder="Minimum 8 characters">
      <button type="submit">Create admin account</button>
    </form>
  <?php endif; ?>
</div>
</body>
</html>
