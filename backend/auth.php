<?php
require_once __DIR__ . '/db.php';

function get_auth_header(): string {
    // Apache often strips Authorization from $_SERVER — check the fallbacks too
    if (!empty($_SERVER['HTTP_AUTHORIZATION']))          return $_SERVER['HTTP_AUTHORIZATION'];
    if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) return $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    if (function_exists('apache_request_headers')) {
        $h = apache_request_headers();
        return $h['Authorization'] ?? $h['authorization'] ?? '';
    }
    return '';
}

function bearer_token(): ?string {
    return preg_match('/^Bearer\s+(\S+)$/i', get_auth_header(), $m) ? $m[1] : null;
}

/** Tokens are stored hashed so a DB leak doesn't leak live sessions. */
function hash_token(string $token): string {
    return hash('sha256', $token);
}

/** Public shape of an admin row. */
function admin_public(array $a): array {
    return [
        'id'            => (int) $a['id'],
        'username'      => $a['username'],
        'name'          => $a['name'],
        'email'         => $a['email'],
        'role'          => $a['role'],
        'is_active'     => (bool) $a['is_active'],
        'last_login_at' => $a['last_login_at'],
        'created_at'    => $a['created_at'],
    ];
}

/**
 * Require a valid admin session. Returns the logged-in admin row.
 * Pass a role ('admin') to restrict an endpoint to that role.
 */
function require_admin(?string $role = null): array {
    $token = bearer_token();
    if (!$token) json_error('Unauthorized', 401);

    $stmt = get_db()->prepare(
        'SELECT a.* FROM admin_tokens t JOIN admins a ON a.id = t.admin_id
          WHERE t.token = ? AND t.expires_at > NOW() AND a.is_active = 1'
    );
    $stmt->execute([hash_token($token)]);
    $admin = $stmt->fetch();
    if (!$admin) json_error('Invalid or expired session', 401);

    if ($role !== null && $admin['role'] !== $role) {
        json_error('You do not have permission to do that', 403);
    }
    return $admin;
}
