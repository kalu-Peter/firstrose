<?php
/** Small helpers shared by all endpoints. */

function json_out($data, int $status = 200): void {
    if (!headers_sent()) http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Send the JSON response to the client now, then run $after (e.g. sending
 * emails) without making the user wait. Falls back to running it first when
 * the server can't finish the request early.
 */
function json_out_then($data, int $status, callable $after): void {
    $canFinish = function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
    if (!$canFinish) {
        $after();
        json_out($data, $status);
    }
    ignore_user_abort(true);
    if (!headers_sent()) http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    function_exists('fastcgi_finish_request') ? fastcgi_finish_request() : litespeed_finish_request();
    try { $after(); } catch (Throwable $e) { error_log('After-response task failed: ' . $e->getMessage()); }
    exit;
}

function json_error(string $message, int $status = 400, array $extra = []): void {
    json_out(['error' => $message] + $extra, $status);
}

function method(): string {
    return $_SERVER['REQUEST_METHOD'] ?? 'GET';
}

/** Allow only the given HTTP methods. */
function allow_methods(string ...$methods): void {
    if (!in_array(method(), $methods, true)) json_error('Method not allowed', 405);
}

/** Decoded JSON request body (empty array when missing/invalid). */
function body(): array {
    static $data = null;
    if ($data === null) {
        $raw  = file_get_contents('php://input');
        $data = $raw ? (json_decode($raw, true) ?: []) : [];
        if (!is_array($data)) $data = [];
    }
    return $data;
}

function is_valid_date($s): bool {
    if (!is_string($s) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return false;
    [$y, $m, $d] = array_map('intval', explode('-', $s));
    return checkdate($m, $d, $y);
}

function require_date($value, string $field): string {
    if (!is_valid_date($value)) json_error("Invalid or missing date: $field");
    return $value;
}

/** "YYYY-MM" → [first day, first day of next month] (half-open range). */
function month_range(?string $month): array {
    if (!$month || !preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
    $start = $month . '-01';
    $end   = date('Y-m-d', strtotime("$start +1 month"));
    return [$start, $end];
}

/** Iterate dates in [from, to) as Y-m-d strings. */
function date_range(string $from, string $to): array {
    $out = [];
    $d   = new DateTimeImmutable($from);
    $end = new DateTimeImmutable($to);
    while ($d < $end) {
        $out[] = $d->format('Y-m-d');
        $d = $d->modify('+1 day');
    }
    return $out;
}

function nullable_int($v): ?int {
    return ($v === null || $v === '' ) ? null : (int) $v;
}

