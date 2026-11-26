<?php
/**
 * Bootstrap for every API endpoint: JSON error handling + CORS.
 * Include this FIRST in each endpoint.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/helpers.php';

// Errors must come back as JSON, never HTML
ini_set('display_errors', '0');
ini_set('html_errors', '0');
error_reporting(E_ALL);

set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline): bool {
    if (!(error_reporting() & $errno)) return false;
    error_log("PHP error: $errstr in $errfile:$errline");
    json_error('Server error: ' . $errstr, 500);
});

set_exception_handler(function (Throwable $e): void {
    error_log('Uncaught: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    $msg = $e instanceof PDOException ? 'Database error' : 'Server error';
    if (CORS_ALLOW_LOCALHOST) $msg .= ': ' . $e->getMessage();   // verbose in local dev only
    json_error($msg, 500);
});

register_shutdown_function(function (): void {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) http_response_code(500);
        echo json_encode(['error' => 'Fatal: ' . $e['message']]);
    }
});

// ── CORS ──────────────────────────────────────────────────────────────────────
// Apache (.htaccess) also sets these in production; PHP does it here so the
// API works under `php -S` during local development too.
$origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = array_map('trim', explode(',', CORS_ORIGINS));
$isLocal = CORS_ALLOW_LOCALHOST && preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#', $origin);

if ($origin && (in_array($origin, $allowed, true) || $isLocal)) {
    header("Access-Control-Allow-Origin: $origin");
    header('Vary: Origin');
} elseif (!$origin) {
    // same-origin / server-to-server: nothing to add
} else {
    header('Access-Control-Allow-Origin: ' . $allowed[0]);
}
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Max-Age: 86400');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}
