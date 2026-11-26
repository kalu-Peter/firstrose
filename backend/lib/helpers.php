<?php
/** Small helpers shared by all endpoints. */

function json_out($data, int $status = 200): void {
    if (!headers_sent()) http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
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

function send_mail(string $to, string $subject, string $body, ?string $replyTo = null): void {
    if (!SEND_EMAILS) return;
    $headers = 'From: ' . FROM_EMAIL . "\r\n"
             . ($replyTo ? "Reply-To: $replyTo\r\n" : '')
             . 'Content-Type: text/plain; charset=UTF-8';
    @mail($to, $subject, $body, $headers);
}
