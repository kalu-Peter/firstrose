<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/helpers.php';

function get_db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_NAME),
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            // Real reason goes to the server error log (cPanel: error_log file / Errors page)
            error_log(sprintf('DB connection failed (host=%s db=%s user=%s): %s', DB_HOST, DB_NAME, DB_USER, $e->getMessage()));
            if (PHP_SAPI === 'cli') {
                fwrite(STDERR, 'Database connection failed: ' . $e->getMessage() . PHP_EOL);
                exit(1);
            }
            json_error('Database connection failed', 500);
        }
    }
    return $pdo;
}
